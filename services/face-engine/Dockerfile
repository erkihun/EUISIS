# Face engine for Modules/FaceVerification (ADR 0063). Internal network only.
FROM python:3.12-slim

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    FACE_ENGINE_HOST=0.0.0.0 \
    FACE_ENGINE_PORT=8090 \
    FACE_ENGINE_MODELS=/srv/face-engine/models

WORKDIR /srv/face-engine

COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt

COPY face_engine ./face_engine
COPY download_models.py .
# The models are fetched at build time and checked against their SHA-256.
RUN python download_models.py /srv/face-engine/models

RUN useradd --system --uid 10090 --no-create-home faceengine
USER faceengine

EXPOSE 8090
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD python -c "import os,urllib.request;r=urllib.request.Request('http://127.0.0.1:8090/health',headers={'X-Face-Engine-Key':os.environ['FACE_ENGINE_KEY']});urllib.request.urlopen(r,timeout=4)"

CMD ["python", "-m", "face_engine"]
