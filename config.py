# config.py
import os
import json
import logging
import copy
from typing import Optional
from dotenv import load_dotenv

load_dotenv()

USER_CONFIG_DIR = "user_configs"
CONFIG_PATH = "config.json"

DEFAULT_CONFIG = {
    "whisper": { "language": "ko", "task": "transcribe", "temperature": 0.0, "condition_on_previous_text": True, "no_repeat_ngram_size": 3, "repetition_penalty": 1.2, "log_prob_threshold": -0.6, "compression_ratio_threshold": 1.6, "beam_size": 5, "best_of": 1, "no_speech_threshold": 0.6, "initial_prompt": None },
    "vad": { "engine": "silero", "threshold_on": 0.28, "threshold_off": 0.25, "window_ms": 400, "pre_speech_ms": 280, "min_speech_ms": 120, "max_silence_ms": 800, "trail_pad_ms": 160, "max_segment_sec": 12, "buffer_flush_length": 30, "flush_timeout": 1.4 },
    "model": { "name": "large-v3", "device": "cuda", "compute_type": "float16" },
    "translation": { "engine": "papago", "target_langs": ["en", "ja", "zh"] },
    "processing": { "use_kss": True }
}

def deep_update(d, u):
    for k, v in u.items():
        if isinstance(v, dict) and isinstance(d.get(k), dict):
            deep_update(d[k], v)
        else:
            d[k] = v

def load_global_config():
    os.makedirs(USER_CONFIG_DIR, exist_ok=True)
    cfg = copy.deepcopy(DEFAULT_CONFIG)
    if os.path.exists(CONFIG_PATH):
        with open(CONFIG_PATH, "r", encoding="utf-8") as f:
            try:
                file_cfg = json.load(f)
                deep_update(cfg, file_cfg)
            except json.JSONDecodeError:
                logging.error(f"{CONFIG_PATH} 파일이 손상되었습니다.")
    return cfg

def load_user_config(user_id: Optional[str]):
    cfg = load_global_config()
    if user_id:
        user_config_path = os.path.join(USER_CONFIG_DIR, f"config_{user_id}.json")
        if os.path.exists(user_config_path):
            with open(user_config_path, "r", encoding="utf-8") as f:
                try:
                    user_cfg = json.load(f)
                    deep_update(cfg, user_cfg)
                    logging.info(f"[{user_id}] Loaded user-specific config from {user_config_path}")
                except json.JSONDecodeError:
                    logging.error(f"사용자 설정 파일({user_config_path})이 손상되었습니다.")
    return cfg

def save_user_config(user_id: str, new_opts: dict):
    save_path = os.path.join(USER_CONFIG_DIR, f"config_{user_id}.json")
    current_user_config = {}
    if os.path.exists(save_path):
        with open(save_path, "r", encoding="utf-8") as f:
            current_user_config = json.load(f)
    deep_update(current_user_config, new_opts)
    with open(save_path, "w", encoding="utf-8") as f:
        json.dump(current_user_config, f, ensure_ascii=False, indent=2)

def save_global_config(new_opts: dict):
    global_cfg = load_global_config()
    deep_update(global_cfg, new_opts)
    with open(CONFIG_PATH, "w", encoding="utf-8") as f:
        json.dump(global_cfg, f, ensure_ascii=False, indent=2)