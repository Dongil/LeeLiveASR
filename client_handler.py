# client_handler.py
import asyncio
import json
import logging
import re
from collections import deque
from typing import Dict, Optional, List

import numpy as np
import kss
from aiohttp import web, WSCloseCode

from audio_processing import StreamingSileroVAD, UtterCollector, int16_to_float32, BYTES_PER_FRAME, FRAME_MS
from config import deep_update, save_user_config, save_global_config, load_user_config
from correction import correct_with_gemini
from translation import Translator

class ClientHandler:
    """
    Handles all logic for a single WebSocket client connection, including
    audio processing, VAD, transcription, correction, and translation.
    """
    def __init__(self,
                 ws: web.WebSocketResponse,
                 log_id: str,
                 user_id: Optional[str],
                 whisper_model,
                 gemini_model,
                 translators: Dict[str, Translator],
                 silero_device: str):

        self.ws = ws
        self.log_id = log_id
        self.user_id = user_id
        self.whisper_model = whisper_model
        self.gemini_model = gemini_model
        self.translators = translators
        self.silero_device = silero_device
        self.loop = asyncio.get_event_loop()

        # --- Client State Initialization ---
        self.client_config = load_user_config(self.user_id)
        self.client_whisper_opts = {**self.client_config["whisper"]}

        self.silero = StreamingSileroVAD(window_ms=self.client_config["vad"]["window_ms"], device=self.silero_device)
        self.collector = UtterCollector(**self.client_config["vad"], frame_ms=FRAME_MS)

        self.processing_lock = asyncio.Lock()
        self.sentence_buffer = ""
        
        # Contextual history for models
        self.whisper_context_deque = deque(maxlen=5)
        self.gemini_context_history = deque(maxlen=10)

        # Audio buffers
        self.transcribe_buffer = bytearray()
        self.audio_receive_buffer = bytearray()
        self.state_speech = False

        self.last_audio_time = self.loop.time()
        self.watcher_task: Optional[asyncio.Task] = None
        self.is_finalizing = False

    async def handle_connection(self):
        """Main entry point for handling a client connection."""
        logging.info(f"[{self.log_id}] Client connected.")
        await self._send_info("connected.")
        self.watcher_task = asyncio.create_task(self._silence_watcher())

        try:
            while not self.ws.closed:
                msg = await self.ws.receive()
                if msg.type == web.WSMsgType.BINARY:
                    await self._handle_binary(msg.data)
                elif msg.type == web.WSMsgType.TEXT:
                    await self._handle_text(msg.data)
                elif msg.type in (web.WSMsgType.CLOSE, web.WSMsgType.CLOSING, web.WSMsgType.CLOSED):
                    break
        except Exception as e:
            logging.error(f"[{self.log_id}] WebSocket handler caught an exception: {e}", exc_info=True)
        finally:
            await self._cleanup()

    async def _handle_binary(self, data: bytes):
        """Processes incoming binary audio data."""
        self.last_audio_time = self.loop.time()
        self.audio_receive_buffer.extend(data[4:]) # Skip 4-byte sequence number
        
        while len(self.audio_receive_buffer) >= BYTES_PER_FRAME:
            frame_bytes = bytes(self.audio_receive_buffer[:BYTES_PER_FRAME])
            del self.audio_receive_buffer[:BYTES_PER_FRAME]

            pcm16 = np.frombuffer(frame_bytes, dtype=np.int16)
            prob = self.silero.push_and_get_prob(pcm16)

            vad_cfg = self.client_config["vad"]
            VAD_ON, VAD_OFF = float(vad_cfg.get("threshold_on")), float(vad_cfg.get("threshold_off"))

            is_speech = prob >= VAD_ON if not self.state_speech else prob > VAD_OFF
            if is_speech != self.state_speech:
                self.state_speech = is_speech

            chunk = self.collector.push(frame_bytes, is_speech)
            if chunk:
                self.transcribe_buffer.extend(chunk)
            
            await self._process_transcription_buffer()

    async def _handle_text(self, msg_data: str):
        """Processes incoming JSON text messages."""
        try:
            data = json.loads(msg_data)
        except json.JSONDecodeError:
            return

        msg_type = data.get("type")
        if msg_type == "get_config":
            await self._send_config()
        elif msg_type == "config":
            opts = data.get("options", {})
            persist = bool(data.get("persist", False))
            
            deep_update(self.client_config, opts)
            self._apply_config_updates(opts)

            if persist:
                if self.user_id:
                    save_user_config(self.user_id, opts)
                else:
                    save_global_config(opts)
                await self._send_ack("config applied & saved.")
            else:
                await self._send_ack("config applied (memory only).")

    def _apply_config_updates(self, opts: dict):
        """Applies configuration changes to the running client instance."""
        if "whisper" in opts:
            self.client_whisper_opts.update(self.client_config["whisper"])
            logging.info(f"[{self.log_id}] Whisper config updated.")

        if "vad" in opts:
            vad_cfg = self.client_config["vad"]
            self.silero = StreamingSileroVAD(window_ms=vad_cfg["window_ms"], device=self.silero_device)
            self.collector = UtterCollector(**vad_cfg, frame_ms=FRAME_MS)
            logging.info(f"[{self.log_id}] VAD config updated.")

        if "processing" in opts:
            use_kss = self.client_config.get("processing", {}).get("use_kss")
            logging.info(f"[{self.log_id}] Processing config updated: use_kss={use_kss}")

        if "translation" in opts:
            engine = self.client_config.get("translation", {}).get("engine")
            langs = self.client_config.get("translation", {}).get("target_langs")
            logging.info(f"[{self.log_id}] Translation config updated: engine={engine}, langs={langs}")

    async def _process_transcription_buffer(self, is_final: bool = False):
        """Transcribes audio from the buffer and sends the result."""
        MIN_CHUNK_BYTES = int(1.5 * 16000 * 2) # 1.5 seconds of audio
        if len(self.transcribe_buffer) < (MIN_CHUNK_BYTES if not is_final else BYTES_PER_FRAME):
            return

        async with self.processing_lock:
            arr16 = np.frombuffer(bytes(self.transcribe_buffer), dtype=np.int16)
            self.transcribe_buffer.clear()
            f32 = int16_to_float32(arr16)

            whisper_prompt = " ".join(self.whisper_context_deque)
            transcribe_opts = self.client_whisper_opts.copy()
            transcribe_opts.pop('initial_prompt', None)

            segments, _ = self.whisper_model.transcribe(f32, initial_prompt=whisper_prompt, **transcribe_opts)

            text_fragment = "".join(s.text for s in segments).strip()
            text_fragment = re.sub(r'[^\x20-\x7E가-힣\s.,?!]', '', text_fragment)

            if text_fragment:
                await self._send_stt(text_fragment, is_final_flush=is_final)

    async def _send_stt(self, text_to_send: str, is_final_flush: bool = False):
        """Splits text into sentences using KSS and sends them."""
        use_kss = self.client_config.get("processing", {}).get("use_kss", True)

        if not use_kss:
            text_fragment = text_to_send.strip()
            if text_fragment:
                self.whisper_context_deque.append(text_fragment)
                await self._send_single_sentence(text_fragment)
            return

        text_to_send = text_to_send.strip()
        if not text_to_send and not is_final_flush:
            return

        self.sentence_buffer += " " + text_to_send
        sentences = kss.split_sentences(self.sentence_buffer.strip())

        if is_final_flush and sentences:
            for sentence in sentences:
                await self._process_and_send_sentence(sentence)
            self.sentence_buffer = ""
            return

        if len(sentences) > 1:
            for sentence in sentences[:-1]:
                await self._process_and_send_sentence(sentence)
            self.sentence_buffer = sentences[-1]

    async def _process_and_send_sentence(self, sentence: str):
        """Helper to manage context and send a single sentence."""
        sentence = sentence.strip()
        if sentence:
            self.whisper_context_deque.append(sentence)
            await self._send_single_sentence(sentence)

    async def _send_single_sentence(self, text: str):
        """Corrects, translates, and sends a single final sentence."""
        text = text.strip()
        if not text or self.ws.closed:
            return

        # Gemini Correction
        corrected_text = await correct_with_gemini(self.gemini_model, text, list(self.gemini_context_history))
        self.gemini_context_history.append(corrected_text)

        # Translation
        trans_cfg = self.client_config.get("translation", {})
        engine_name = trans_cfg.get("engine")
        target_langs = trans_cfg.get("target_langs", [])
        translations: List[str] = []

        if engine_name and target_langs and engine_name in self.translators:
            translator = self.translators[engine_name]
            tasks = [translator.translate(corrected_text, lang) for lang in target_langs]
            if tasks:
                translations = await asyncio.gather(*tasks)
        
        # Send response
        response = {"type": "stt", "text": corrected_text, "translations": translations}
        await self._send_json(response)
        logging.info(f"[{self.log_id}] STT: {corrected_text} | Translated: {translations}")

    async def _silence_watcher(self):
        """Periodically checks for silence and flushes buffers if needed."""
        flush_timeout = self.client_config["vad"].get("flush_timeout", 1.4)
        while not self.ws.closed:
            await asyncio.sleep(0.5)
            now = self.loop.time()
            is_silent = (now - self.last_audio_time) > flush_timeout
            has_data = self.collector.collected or self.transcribe_buffer or self.sentence_buffer
            
            if is_silent and has_data:
                async with self.processing_lock:
                    # Double-check after acquiring lock to prevent race conditions
                    if (now - self.last_audio_time) > flush_timeout:
                        logging.info(f"[{self.log_id}] Silence detected. Flushing all buffers...")
                        await self._flush_all_buffers()
                        self.last_audio_time = now # Reset timer after flush

    async def _flush_all_buffers(self):
        """Finalizes and processes all remaining data in buffers."""
        if self.is_finalizing: return
        self.is_finalizing = True

        try:
            if self.collector.collected:
                chunk = self.collector._finalize()
                if chunk:
                    self.transcribe_buffer.extend(chunk)

            if self.transcribe_buffer:
                await self._process_transcription_buffer(is_final=True)
            
            if self.sentence_buffer:
                await self._send_stt("", is_final_flush=True)
        finally:
            self.is_finalizing = False


    async def _cleanup(self):
        """Cleans up resources on client disconnection."""
        logging.info(f"[{self.log_id}] Cleaning up client connection...")
        if self.watcher_task:
            self.watcher_task.cancel()
            try: await self.watcher_task
            except asyncio.CancelledError: pass

        # Process any remaining data before closing
        await self._flush_all_buffers()

        logging.info(f"[{self.log_id}] Client disconnected")
        if not self.ws.closed:
            await self.ws.close(code=WSCloseCode.GOING_AWAY, message=b'Server shutdown')

    # --- WebSocket Helper Methods ---
    async def _send_json(self, data: dict):
        if self.ws.closed: return
        try:
            await self.ws.send_str(json.dumps(data, ensure_ascii=False))
        except ConnectionResetError:
            logging.warning(f"[{self.log_id}] Connection reset while sending message.")
        except Exception as e:
            logging.warning(f"[{self.log_id}] Could not send message: {e}")

    async def _send_info(self, msg: str):
        await self._send_json({"type": "info", "text": msg})

    async def _send_ack(self, msg: str):
        await self._send_json({"type": "ack", "text": msg})

    async def _send_config(self):
        await self._send_json({"type": "config", "data": self.client_config})