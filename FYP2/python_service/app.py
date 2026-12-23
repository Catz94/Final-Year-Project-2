import os
import json
import re
import tempfile
import threading
import sys
from pathlib import Path
import traceback

from fastapi import FastAPI, File, HTTPException, UploadFile
from pydantic import BaseModel

# NVIDIA's Windows wheels place CUDA runtime DLLs in package subdirectories.
# Keep these handles alive so CTranslate2 can resolve cuBLAS/cuDNN at inference.
CUDA_DLL_DIRECTORY_HANDLES = []
if os.name == "nt":
    nvidia_packages = Path(sys.prefix) / "Lib" / "site-packages" / "nvidia"
    dll_paths = []
    for relative_directory in ("cublas/bin", "cudnn/bin", "cuda_runtime/bin", "cuda_nvrtc/bin"):
        dll_directory = nvidia_packages / relative_directory
        if dll_directory.is_dir():
            dll_paths.append(str(dll_directory))
            CUDA_DLL_DIRECTORY_HANDLES.append(os.add_dll_directory(str(dll_directory)))
    if dll_paths:
        os.environ["PATH"] = os.pathsep.join(dll_paths + [os.environ.get("PATH", "")])

from faster_whisper import WhisperModel
from faster_whisper.audio import decode_audio

app = FastAPI(title="Local Whisper Service")

MODEL_NAME = os.getenv("WHISPER_MODEL", "small")
# Prefer CUDA when available. If model initialization fails (for example, CUDA
# libraries are missing), startup falls back to the existing CPU/int8 setup.
DEVICE = os.getenv("WHISPER_DEVICE", "cuda")
COMPUTE_TYPE = os.getenv("WHISPER_COMPUTE_TYPE", "float16")
SUPPORTED_MODELS = {"tiny", "base", "small", "medium", "large-v3", "large-v3-turbo"}
SUPPORTED_LANGUAGES = {"zh", "en", "ms"}
SETTINGS_PATH = Path(os.getenv(
    "WHISPER_SETTINGS_PATH",
    str(Path(__file__).resolve().parents[1] / "storage" / "app" / "whisper" / "whisper-settings.json"),
))
model_lock = threading.RLock()
model = None


def select_supported_language(probabilities):
    """Rank only supported languages; reject strongly out-of-scope detections."""
    scores = dict(probabilities)
    language = max(("zh", "en", "ms"), key=lambda code: scores.get(code, 0.0))
    score = scores.get(language, 0.0)
    top_score = max(scores.values(), default=0.0)
    if score <= 0 or (top_score >= 0.65 and score < top_score * 0.15):
        raise HTTPException(status_code=422, detail="Speech was unclear or outside Chinese, English and Malay. Please repeat or use the keyboard.")
    return language, score


class ModelSelection(BaseModel):
    model: str


def persist_model_selection(selected_model: str) -> None:
    temporary_settings_path = None
    try:
        SETTINGS_PATH.parent.mkdir(parents=True, exist_ok=True)
        with tempfile.NamedTemporaryFile(mode="w", encoding="utf-8", suffix=".tmp", dir=SETTINGS_PATH.parent, delete=False) as settings_file:
            json.dump({"model": selected_model}, settings_file)
            temporary_settings_path = settings_file.name
        os.replace(temporary_settings_path, SETTINGS_PATH)
    except OSError as exc:
        if temporary_settings_path and os.path.exists(temporary_settings_path):
            os.remove(temporary_settings_path)
        raise HTTPException(status_code=503, detail="The model selection could not be saved on this computer.") from exc

@app.on_event("startup")
def load_model():
    global model, MODEL_NAME, DEVICE, COMPUTE_TYPE
    try:
        saved_model = json.loads(SETTINGS_PATH.read_text(encoding="utf-8")).get("model")
        if saved_model in SUPPORTED_MODELS:
            MODEL_NAME = saved_model
    except (OSError, json.JSONDecodeError, AttributeError):
        pass
    print(f"Loading Faster-Whisper model={MODEL_NAME}, device={DEVICE}, compute_type={COMPUTE_TYPE}")
    try:
        if DEVICE == "cuda":
            import ctranslate2
            if ctranslate2.get_cuda_device_count() < 1:
                raise RuntimeError("CTranslate2 cannot see a CUDA device")
        model = WhisperModel(MODEL_NAME, device=DEVICE, compute_type=COMPUTE_TYPE)
    except Exception as exc:
        if DEVICE != "cuda":
            raise
        print(f"CUDA initialization failed ({type(exc).__name__}: {exc}); falling back to CPU/int8")
        DEVICE, COMPUTE_TYPE = "cpu", "int8"
        model = WhisperModel(MODEL_NAME, device=DEVICE, compute_type=COMPUTE_TYPE)
    print("Faster-Whisper ready")

@app.get("/health")
def health():
    with model_lock:
        return {
            "status": "ok",
            "model": MODEL_NAME,
            "device": DEVICE,
            "compute_type": COMPUTE_TYPE,
        }


@app.get("/models")
def list_models():
    with model_lock:
        return {
            "active_model": MODEL_NAME,
            "device": DEVICE,
            "compute_type": COMPUTE_TYPE,
            "models": sorted(SUPPORTED_MODELS),
        }


@app.post("/configure")
def configure_model(selection: ModelSelection):
    global model, MODEL_NAME
    selected_model = selection.model.strip()
    if selected_model not in SUPPORTED_MODELS:
        raise HTTPException(status_code=400, detail="Unsupported Whisper model selection")

    with model_lock:
        if selected_model == MODEL_NAME and model is not None:
            persist_model_selection(selected_model)
            return {"status": "ok", "model": MODEL_NAME, "reloaded": False}

        try:
            replacement_model = WhisperModel(selected_model, device=DEVICE, compute_type=COMPUTE_TYPE)
        except Exception as exc:
            traceback.print_exc()
            raise HTTPException(status_code=503, detail=f"Could not load {selected_model}: {type(exc).__name__}: {exc}") from exc

        persist_model_selection(selected_model)

        model = replacement_model
        MODEL_NAME = selected_model

    print(f"Faster-Whisper switched to model={MODEL_NAME}, device={DEVICE}, compute_type={COMPUTE_TYPE}")
    return {"status": "ok", "model": MODEL_NAME, "reloaded": True}

@app.post("/transcribe")
async def transcribe(audio: UploadFile = File(...), language: str = "auto"):
    if language not in SUPPORTED_LANGUAGES | {"auto"}:
        raise HTTPException(status_code=400, detail="Unsupported spoken language")
    if not audio.filename:
        raise HTTPException(status_code=400, detail="Audio file is missing")
    suffix = Path(audio.filename).suffix or ".webm"
    tmp_path = None
    try:
        content = await audio.read()
        if not content:
            raise HTTPException(status_code=400, detail="Audio file is empty")
        if len(content) > 30 * 1024 * 1024:
            raise HTTPException(status_code=413, detail="Audio file is larger than 30 MB")
        with tempfile.NamedTemporaryFile(delete=False, suffix=suffix) as tmp:
            tmp.write(content)
            tmp_path = tmp.name
        with model_lock:
            if model is None:
                raise HTTPException(status_code=503, detail="Whisper model is not loaded")
            waveform = decode_audio(tmp_path, sampling_rate=16000)
            detection_score = None
            if language == "auto":
                try:
                    _, _, probabilities = model.detect_language(audio=waveform, vad_filter=True, language_detection_segments=3)
                except (ValueError, IndexError):
                    raise HTTPException(status_code=422, detail="No clear speech was detected. Please repeat or use the keyboard.")
                selected_language, detection_score = select_supported_language(probabilities)
            else:
                selected_language = language
            # Force the selected language for this recording only. Keep transcription
            # mode so code-switched words can remain in their original language.
            segments, info = model.transcribe(waveform, language=selected_language, task="transcribe", vad_filter=True, condition_on_previous_text=False)
            text = "".join(segment.text for segment in segments).strip()
        if re.search(r"[\uac00-\ud7af\u1100-\u11ff\u3130-\u318f\u3040-\u30ff\u0400-\u04ff]", text):
            raise HTTPException(status_code=422, detail="The transcription contains unclear speech. Please repeat or use the keyboard.")
        return {"text": text, "language": selected_language, "language_probability": detection_score}
    except HTTPException:
        raise
    except Exception as exc:
        traceback.print_exc()
        raise HTTPException(status_code=500,detail=f"Transcription failed: {type(exc).__name__}: {exc}")
    finally:
        if tmp_path and os.path.exists(tmp_path):
            os.remove(tmp_path)
