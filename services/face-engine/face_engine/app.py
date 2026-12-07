"""HTTP face engine for አገልጋይ (ADR 0063, services/face-engine/README.md).

Two routes, both behind one shared key the platform sends in X-Face-Engine-Key:

  GET  /health       the engine version and the feature model's name
  POST /v1/analyze   {"images": ["<base64 JPEG/PNG/WebP>", ...]} -> one reading per image

Nothing is written to disk and nothing is logged about the images. Listen
only on the internal network: the platform is the only caller.
"""

from __future__ import annotations

import base64
import binascii
import hmac
import logging
import os
from contextlib import asynccontextmanager

from fastapi import FastAPI, HTTPException, Request
from fastapi.responses import JSONResponse
from pydantic import BaseModel, Field

from .engine import ENGINE_VERSION, FEATURE_MODEL, EngineError, FaceEngine

MAX_IMAGES = 6
MAX_IMAGE_BYTES = 2 * 1024 * 1024
MAX_BODY_BYTES = 12 * 1024 * 1024

log = logging.getLogger("face_engine")


class AnalyzeRequest(BaseModel):
    images: list[str] = Field(min_length=1, max_length=MAX_IMAGES)


def create_app(engine: FaceEngine | None = None, key: str | None = None) -> FastAPI:
    shared_key = key if key is not None else os.environ.get("FACE_ENGINE_KEY", "")
    if len(shared_key) < 32:
        raise RuntimeError("FACE_ENGINE_KEY must be set to at least 32 characters")
    state: dict[str, FaceEngine] = {}

    @asynccontextmanager
    async def lifespan(_: FastAPI):
        state["engine"] = engine or FaceEngine(os.environ.get("FACE_ENGINE_MODELS", os.path.join(os.path.dirname(__file__), "..", "models")))
        yield
        state.clear()

    app = FastAPI(title="Agelgay face engine", version=ENGINE_VERSION, docs_url=None, redoc_url=None, openapi_url=None, lifespan=lifespan)

    @app.middleware("http")
    async def guard(request: Request, call_next):
        supplied = request.headers.get("x-face-engine-key", "")
        if not hmac.compare_digest(supplied.encode(), shared_key.encode()):
            return JSONResponse({"error": "unauthorized"}, status_code=401)
        length = request.headers.get("content-length")
        if length is not None and (not length.isdigit() or int(length) > MAX_BODY_BYTES):
            return JSONResponse({"error": "too_large"}, status_code=413)
        return await call_next(request)

    @app.get("/health")
    def health() -> dict:
        return {"status": "ok" if "engine" in state else "starting", "version": ENGINE_VERSION, "feature_model": FEATURE_MODEL}

    @app.post("/v1/analyze")
    def analyze(body: AnalyzeRequest) -> dict:
        current = state.get("engine")
        if current is None:
            raise HTTPException(status_code=503, detail="starting")
        readings = []
        for encoded in body.images:
            try:
                data = base64.b64decode(encoded, validate=True)
            except (binascii.Error, ValueError):
                readings.append({"error": "image_unreadable"})
                continue
            if len(data) > MAX_IMAGE_BYTES:
                readings.append({"error": "image_too_large"})
                continue
            try:
                readings.append(current.read(data).as_dict())
            except EngineError as error:
                readings.append({"error": str(error)})
            except Exception:  # noqa: BLE001 - one bad image never fails the others or leaks a trace
                log.exception("analysis failed")
                readings.append({"error": "analysis_failed"})
        return {"version": ENGINE_VERSION, "feature_model": FEATURE_MODEL, "readings": readings}

    return app
