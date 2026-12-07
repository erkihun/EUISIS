# Face engine

The internal service that reads faces for `Modules/FaceVerification`
(ADR 0063). It receives pictures, finds the face in each, and returns
numbers: where the face is, how far the head is turned, how sharp and how
bright the picture is, and a 128-number face feature. It knows no employees,
stores nothing, and never compares two people: all matching, liveness rules,
lockout and audit happen in the Laravel module.

- Detection: OpenCV **YuNet** (`face_detection_yunet_2023mar.onnx`).
- Feature: OpenCV **SFace** (`face_recognition_sface_2021dec.onnx`), the
  feature model the module records as `sface-2021dec`.
- Both models come from the OpenCV Zoo under the Apache 2.0 licence and are
  checked against fixed SHA-256 sums when downloaded and when the engine starts.

## API

All requests need the header `X-Face-Engine-Key` with the shared key.

| Method | Path | Body | Answer |
| --- | --- | --- | --- |
| GET | `/health` | | `{status, version, feature_model}` |
| POST | `/v1/analyze` | `{images: [base64 JPEG/PNG, at most 6, each up to 2 MB]}` | `{version, feature_model, readings: [...]}` |

A request body over 12 MB is refused with 413; a wrong or missing key with 401.

## Settings (environment)

| Variable | Default | Meaning |
| --- | --- | --- |
| `FACE_ENGINE_KEY` | none, required | shared key, at least 32 characters; the same value as `FACE_ENGINE_KEY` in the Laravel `.env`. The engine does not start without it. |
| `FACE_ENGINE_HOST` | `127.0.0.1` (`0.0.0.0` in the image) | listen address |
| `FACE_ENGINE_PORT` | `8090` | listen port |
| `FACE_ENGINE_MODELS` | `./models` | folder with the two model files |
| `FACE_ENGINE_LOG_LEVEL` | `warning` | uvicorn log level |

## Run with Docker (production)

```sh
docker build -t agelgay/face-engine services/face-engine
docker run -d --name face-engine --restart unless-stopped \
  -e FACE_ENGINE_KEY=... --network <internal network> agelgay/face-engine
```

The image downloads and checks the models at build time, runs as a non-root
user (uid 10090), and has a health check. Publish no port to the internet:
only the Laravel servers should reach it. One engine handles one analysis
(3 pictures) in well under a second on an ordinary CPU; run two behind the
load balancer if check-in queues form at shift start.

## Run without Docker

```sh
cd services/face-engine
python -m venv .venv
.venv/bin/pip install -r requirements.txt        # Windows: .venv\Scripts\pip
.venv/bin/python download_models.py models
FACE_ENGINE_KEY=... .venv/bin/python -m face_engine
```

## Tests

```sh
.venv/bin/pip install -r requirements-dev.txt
.venv/bin/python -m pytest -q
```

Real-face tests run when `FACE_ENGINE_SAMPLES` points to a folder with
`lena.jpg` and `messi5.jpg` (the OpenCV sample pictures); without it they are
skipped and the other tests still run.
