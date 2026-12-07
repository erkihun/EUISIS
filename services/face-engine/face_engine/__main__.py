"""python -m face_engine: serve on FACE_ENGINE_HOST:FACE_ENGINE_PORT (127.0.0.1:8090 by default)."""

import os

import uvicorn

from .app import create_app

if __name__ == "__main__":
    uvicorn.run(
        create_app(),
        host=os.environ.get("FACE_ENGINE_HOST", "127.0.0.1"),
        port=int(os.environ.get("FACE_ENGINE_PORT", "8090")),
        workers=1,
        access_log=False,
        log_level=os.environ.get("FACE_ENGINE_LOG_LEVEL", "warning"),
    )
