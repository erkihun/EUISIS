"""Engine tests. Run from services/face-engine:  python -m pytest -q

The tests that need real faces read FACE_ENGINE_SAMPLES (a folder with
lena.jpg and messi5.jpg from opencv/samples/data) and are skipped without it;
the photos are not kept in the repository.
"""

from __future__ import annotations

import base64
import os

import cv2
import numpy as np
import pytest
from fastapi.testclient import TestClient

from face_engine.app import MAX_IMAGES, create_app
from face_engine.engine import FaceEngine, verify_models, yaw_ratio

MODELS = os.path.join(os.path.dirname(__file__), "..", "models")
SAMPLES = os.environ.get("FACE_ENGINE_SAMPLES", "")
KEY = "k" * 40


@pytest.fixture(scope="module")
def engine() -> FaceEngine:
    return FaceEngine(MODELS)


@pytest.fixture(scope="module")
def client(engine: FaceEngine):
    with TestClient(create_app(engine=engine, key=KEY)) as test_client:
        yield test_client


def jpeg(image: np.ndarray) -> str:
    return base64.b64encode(cv2.imencode(".jpg", image)[1].tobytes()).decode()


def sample(name: str) -> bytes:
    path = os.path.join(SAMPLES, name)
    if not SAMPLES or not os.path.isfile(path):
        pytest.skip(f"{name} not in FACE_ENGINE_SAMPLES")
    with open(path, "rb") as handle:
        return handle.read()


def test_refuses_to_start_without_a_long_key():
    with pytest.raises(RuntimeError):
        create_app(engine=object(), key="short")  # type: ignore[arg-type]


def test_refuses_an_altered_model(tmp_path):
    for name in ("yunet.onnx", "sface.onnx"):
        (tmp_path / name).write_bytes(b"not the model")
    with pytest.raises(RuntimeError, match="checksum"):
        verify_models(str(tmp_path))


def test_every_route_needs_the_key(client: TestClient):
    assert client.get("/health").status_code == 401
    assert client.get("/health", headers={"X-Face-Engine-Key": "wrong"}).status_code == 401
    assert client.post("/v1/analyze", json={"images": ["x"]}).status_code == 401
    ok = client.get("/health", headers={"X-Face-Engine-Key": KEY})
    assert ok.status_code == 200 and ok.json()["feature_model"] == "sface-2021dec"


def test_limits_the_number_of_images(client: TestClient):
    blank = jpeg(np.zeros((100, 100, 3), np.uint8))
    response = client.post("/v1/analyze", json={"images": [blank] * (MAX_IMAGES + 1)}, headers={"X-Face-Engine-Key": KEY})
    assert response.status_code == 422


def test_reports_unreadable_and_faceless_images_one_by_one(client: TestClient):
    blank = jpeg(np.full((200, 200, 3), 128, np.uint8))
    response = client.post("/v1/analyze", json={"images": ["%%%", base64.b64encode(b"plain text").decode(), blank]}, headers={"X-Face-Engine-Key": KEY})
    readings = response.json()["readings"]
    assert readings[0] == {"error": "image_unreadable"}
    assert readings[1] == {"error": "image_unreadable"}
    assert readings[2]["faces"] == 0 and readings[2]["problems"] == ["no_face"] and readings[2]["feature"] is None


def test_yaw_sign_follows_the_nose():
    frontal = np.array([[40, 50], [80, 50], [60, 70], [45, 90], [75, 90]], float)
    nose_to_image_right = frontal.copy()
    nose_to_image_right[2, 0] = 72
    nose_to_image_left = frontal.copy()
    nose_to_image_left[2, 0] = 48
    assert abs(yaw_ratio(frontal)) < 1e-9
    assert yaw_ratio(nose_to_image_right) == pytest.approx(0.3)
    assert yaw_ratio(nose_to_image_left) == pytest.approx(-0.3)


def test_same_face_matches_and_another_does_not(engine: FaceEngine):
    lena = sample("lena.jpg")
    first = engine.read(lena)
    assert first.faces == 1 and first.problems == [] and len(first.feature or []) == 128
    assert np.linalg.norm(first.feature) == pytest.approx(1.0, abs=1e-5)

    image = cv2.imdecode(np.frombuffer(lena, np.uint8), cv2.IMREAD_COLOR)
    changed = cv2.convertScaleAbs(cv2.resize(image, None, fx=0.8, fy=0.8), alpha=1.1, beta=10)
    second = engine.read(cv2.imencode(".jpg", changed, [cv2.IMWRITE_JPEG_QUALITY, 70])[1].tobytes())
    assert float(np.dot(first.feature, second.feature)) > 0.6
    assert first.fingerprint != second.fingerprint

    other = cv2.resize(cv2.imdecode(np.frombuffer(sample("messi5.jpg"), np.uint8), cv2.IMREAD_COLOR), None, fx=3, fy=3)
    stranger = engine.read(cv2.imencode(".jpg", other)[1].tobytes())
    assert stranger.faces == 1
    assert float(np.dot(first.feature, stranger.feature)) < 0.3


def test_the_same_photo_twice_has_the_same_fingerprint(engine: FaceEngine):
    lena = sample("lena.jpg")
    assert engine.read(lena).fingerprint == engine.read(lena).fingerprint
