# main.py
import asyncio
import os
import ssl
import logging
import re
import uuid

import numpy as np
from aiohttp import web
import torch
import ctranslate2
from faster_whisper import WhisperModel
from dotenv import load_dotenv

from config import load_global_config
from translation import initialize_translators
from correction import initialize_gemini
from client_handler import ClientHandler

logging.basicConfig(level=logging.INFO, format='[%(levelname)s] %(message)s')
load_dotenv()

# --- 1. 전역 객체 초기화 ---
print("[server] Initializing global components...")

# 설정 로드
CONFIG = load_global_config()

# 번역기 초기화
TRANSLATORS = initialize_translators()

# Gemini 모델 초기화
GEMINI_MODEL = initialize_gemini()

# --- Whisper 모델 로드 (자동 폴백 기능 포함) ---
MODEL_NAME = CONFIG["model"]["name"]
DEVICE = CONFIG["model"]["device"]
COMPUTE_TYPE = CONFIG["model"]["compute_type"]

# 1. 최종적으로 사용할 DEVICE와 COMPUTE_TYPE을 결정하는 로직
final_device = DEVICE
final_compute_type = COMPUTE_TYPE

# CUDA 장치가 없으면 CPU로 강제 전환
if final_device == "cuda" and not torch.cuda.is_available():
    logging.warning("Config requests CUDA, but it's not available. Falling back to CPU.")
    final_device = "cpu"

# 최종 장치가 'cuda'일 경우, 지원하는 compute type 확인
if final_device == "cuda":
    # CTranslate2가 CUDA 장치를 인식하는지 다시 한번 확인
    if ctranslate2.get_cuda_device_count() > 0:
        supported_types = ctranslate2.get_supported_compute_types("cuda")
        logging.info(f"Supported CUDA compute types: {supported_types}")
        
        # config.json에 명시된 타입이 지원되는지 먼저 확인
        if final_compute_type in supported_types:
            logging.info(f"Using configured compute_type '{final_compute_type}' as it is supported.")
        # 지원되지 않으면, 우선순위에 따라 최적의 타입으로 폴백
        elif "float16" in supported_types:
            logging.warning(f"Configured compute_type '{final_compute_type}' is not supported. Falling back to 'float16'.")
            final_compute_type = "float16"
        elif "bfloat16" in supported_types:
            logging.warning(f"Configured compute_type '{final_compute_type}' is not supported. Falling back to 'bfloat16'.")
            final_compute_type = "bfloat16"
        else: # float 계열이 전혀 지원되지 않으면 int8로 폴백
            logging.warning(f"Neither float16 nor bfloat16 is supported on this GPU. Falling back to 'int8'.")
            final_compute_type = "int8"
    else:
        # torch는 CUDA를 찾았지만 CTranslate2가 못 찾는 드문 경우 대비
        logging.error("torch found CUDA but CTranslate2 could not. Falling back to CPU.")
        final_device = "cpu"
        final_compute_type = "int8"

# 최종 장치가 'cpu'일 경우, int8을 권장
if final_device == "cpu":
    supported_types = ctranslate2.get_supported_compute_types("cpu")
    if "int8" in supported_types and final_compute_type != "int8":
        logging.info(f"On CPU, 'int8' is recommended. Changing compute_type to 'int8'.")
        final_compute_type = "int8"
    else:
        # int8을 지원하지 않는 매우 특이한 CPU 아키텍처 대비
        final_compute_type = "auto"

# 최종 결정된 설정으로 모델 로드
print(f"[server] Final model settings: Device='{final_device}', Compute Type='{final_compute_type}'")
print(f"[server] loading whisper... {MODEL_NAME} on {final_device} ({final_compute_type})")

try:
    WHISPER_MODEL = WhisperModel(MODEL_NAME, device=final_device, compute_type=final_compute_type)
    print("[server] whisper ready.")
except Exception as e:
    # 이 로직으로도 문제가 생긴다면 치명적인 상황
    logging.error(f"FATAL: Failed to initialize Whisper model even with auto-detection. Error: {e}")
    exit(1)

# --- 모델 워밍업 ---
print("[server] Warming up model...")
try:
    warm_up_audio = np.zeros(16000, dtype=np.float32)
    _, _ = WHISPER_MODEL.transcribe(warm_up_audio, beam_size=5)
    print("[server] Model warm-up complete.")
except Exception as e:
    print(f"[server] Warning: Model warm-up failed. Error: {e}")

# 최종 결정된 device를 Silero VAD에도 반영
SILERO_DEVICE = final_device 
print(f"[server] Silero VAD engine will use device: {SILERO_DEVICE}")
# --- 2. 웹소켓 핸들러 ---
async def ws_handler(request: web.Request):
    ws = web.WebSocketResponse(max_msg_size=8 * 1024 * 1024)
    await ws.prepare(request)
    
    user_id_raw = request.query.get("id")
    user_id = re.sub(r'[^a-zA-Z0-9_\-]', '', user_id_raw) if user_id_raw else None
    log_id = user_id if user_id else str(uuid.uuid4().hex)[:8]

    client = ClientHandler(
        ws=ws,
        log_id=log_id,
        user_id=user_id,
        whisper_model=WHISPER_MODEL,
        gemini_model=GEMINI_MODEL,
        translators=TRANSLATORS,
        silero_device=SILERO_DEVICE
    )
    await client.handle_connection()
    
    return ws

# --- 3. aiohttp 앱 설정 및 실행 ---
@web.middleware
async def cors_mw(request, handler):
    if request.method == "OPTIONS": resp = web.Response(status=200)
    else: resp = await handler(request)
    if isinstance(resp, web.StreamResponse): return resp
    origin = request.headers.get("Origin")
    allowed_origins = { "http://localhost:8080", "http://127.0.0.1:8080", "https://asr.xenoglobal.co.kr", "https://asr.xenoglobal.co.kr:8448" }
    if origin in allowed_origins:
        resp.headers["Access-Control-Allow-Origin"], resp.headers["Vary"] = origin, "Origin"
        resp.headers["Access-Control-Allow-Methods"], resp.headers["Access-Control-Allow-Headers"] = "GET,POST,OPTIONS", "Content-Type"
        resp.headers["Access-Control-Allow-Credentials"] = "true"
    return resp

app = web.Application(middlewares=[cors_mw])
app.router.add_get("/ws", ws_handler)
app.router.add_route("OPTIONS", "/ws", lambda r: web.Response())

if __name__ == "__main__":
    try:
        ssl_ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
        ssl_ctx.load_cert_chain(r"D:/AutoSet9/server/conf/xenoglobal.co.kr-fullchain.pem", r"D:/AutoSet9/server/conf/newkey.pem")
        print("\n[server] Server is now fully ready and listening on wss://0.0.0.0:8001")
        web.run_app(app, host="0.0.0.0", port=8001, ssl_context=ssl_ctx, print=None)
    except FileNotFoundError:
        print("\n[경고] SSL 인증서 파일을 찾을 수 없습니다. SSL 없이 서버를 시작합니다.")
        print("[server] Server is now fully ready and listening on ws://0.0.0.0:8001")
        web.run_app(app, host="0.0.0.0", port=8001, print=None)