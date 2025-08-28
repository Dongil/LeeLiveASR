# audio_processing.py
from collections import deque
import numpy as np
import torch

SAMPLE_RATE, FRAME_MS, SAMPLES_PER_FRAME, BYTES_PER_FRAME = 16000, 20, 320, 640

def int16_to_float32(pcm16: np.ndarray) -> np.ndarray:
    return (pcm16.astype(np.float32) / 32768.0).copy()

class StreamingSileroVAD:
    def __init__(self, window_ms: int = 400, device: str = "cpu"):
        self.window_ms, self.device = max(100, int(window_ms)), torch.device(device)
        self.model, _ = torch.hub.load(repo_or_dir="snakers4/silero-vad", model="silero_vad", trust_repo=True, verbose=False)
        self.model.to(self.device).eval()
        self.sample_rate, self.frame_samples = 16000, 512
        self.reset()
    def reset(self): self.push_buf, self.prob_hist = np.zeros((0,), dtype=np.int16), deque(maxlen=max(1, round(self.window_ms / 32.0)))
    def _infer_prob_512(self, last512: np.ndarray) -> float:
        f32 = int16_to_float32(last512); t = torch.from_numpy(f32).to(self.device)
        with torch.no_grad(): return float(self.model(t, self.sample_rate).item())
    def push_and_get_prob(self, frame: np.ndarray) -> float:
        self.push_buf = np.concatenate([self.push_buf, frame])
        while self.push_buf.size >= self.frame_samples:
            self.prob_hist.append(self._infer_prob_512(self.push_buf[-self.frame_samples:])); self.push_buf = self.push_buf[SAMPLES_PER_FRAME:]
        return sum(self.prob_hist) / len(self.prob_hist) if self.prob_hist else 0.0

class UtterCollector:
    def __init__(self, **kwargs):
        self.frame_ms = kwargs.get("frame_ms", 20)
        self.pre_frames = max(0, kwargs.get("pre_speech_ms", 280) // self.frame_ms)
        self.min_frames = max(1, kwargs.get("min_speech_ms", 120) // self.frame_ms)
        self.max_silence_frames = max(1, kwargs.get("max_silence_ms", 800) // self.frame_ms)
        self.trail_frames = max(0, kwargs.get("trail_pad_ms", 160) // self.frame_ms)
        self.max_segment_frames = max(1, int((kwargs.get("max_segment_sec", 12.0) * 1000) // self.frame_ms))
        self.reset()
    def reset(self): self.ring, self.collected, self.speeching, self.silence_streak, self.frames_in_utt = deque(maxlen=self.pre_frames), [], False, 0, 0
    def _finalize(self) -> bytes:
        if self.trail_frames > 0: self.collected.extend([b"\x00" * BYTES_PER_FRAME] * self.trail_frames)
        chunk = b"".join(self.collected); self.reset(); return chunk
    def push(self, frame, is_speech):
        if not self.speeching:
            self.ring.append(frame)
            if is_speech: self.speeching, self.frames_in_utt, self.silence_streak, self.collected = True, 0, 0, list(self.ring)
        if self.speeching:
            self.collected.append(frame); self.frames_in_utt += 1
            if self.frames_in_utt >= self.max_segment_frames and self.frames_in_utt >= self.min_frames: return self._finalize()
            if is_speech: self.silence_streak = 0
            else:
                self.silence_streak += 1
                if self.silence_streak >= self.max_silence_frames and self.frames_in_utt >= self.min_frames: return self._finalize()
        return None
