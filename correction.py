# correction.py
import os
import logging
import asyncio
from typing import List
import google.generativeai as genai
from dotenv import load_dotenv

load_dotenv()
GEMINI_API_KEY = os.getenv("GEMINI_API_KEY")

GEMINI_PROMPT = """
... (기존 GEMINI_PROMPT 내용 전체)
"""

def initialize_gemini():
    if GEMINI_API_KEY and GEMINI_API_KEY != 'xxxx':
        try:
            genai.configure(api_key=GEMINI_API_KEY)
            model = genai.GenerativeModel("gemini-1.5-pro-latest")
            logging.info("[server] Gemini model (gemini-1.5-pro-latest) initialized.")
            return model
        except Exception as e:
            logging.warning(f"[server] Warning: Failed to initialize Gemini model: {e}")
    else:
        logging.warning("[server] Warning: GEMINI_API_KEY not set. Gemini correction feature will be disabled.")
    return None

async def correct_with_gemini(gemini_model, text: str, context_history: List[str]) -> str:
    if not gemini_model or not text: return text
    try:
        context = "\n".join(context_history)
        prompt = GEMINI_PROMPT.format(context=context, text=text)
        response = await asyncio.to_thread(gemini_model.generate_content, prompt)
        corrected_text = response.text.strip()
        return corrected_text.split('\n')[0] if corrected_text else text
    except Exception as e:
        logging.error(f"Gemini correction error: {e}")
        return text