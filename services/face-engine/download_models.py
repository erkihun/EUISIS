"""Downloads the two models from the OpenCV model zoo into ./models and checks them.

    python download_models.py [target-folder]

The engine refuses to start on a file whose SHA-256 differs from the one in
face_engine/engine.py, so a corrupt or replaced download never runs.
"""

from __future__ import annotations

import os
import sys
import urllib.request

from face_engine.engine import MODEL_FILES, verify_models

SOURCES = {
    "yunet.onnx": "https://github.com/opencv/opencv_zoo/raw/main/models/face_detection_yunet/face_detection_yunet_2023mar.onnx",
    "sface.onnx": "https://github.com/opencv/opencv_zoo/raw/main/models/face_recognition_sface/face_recognition_sface_2021dec.onnx",
}


def main(target: str) -> None:
    os.makedirs(target, exist_ok=True)
    for file_name, _ in MODEL_FILES.values():
        path = os.path.join(target, file_name)
        if not os.path.isfile(path):
            print(f"downloading {file_name}")
            urllib.request.urlretrieve(SOURCES[file_name], path)
    verify_models(target)
    print("models verified")


if __name__ == "__main__":
    main(sys.argv[1] if len(sys.argv) > 1 else os.path.join(os.path.dirname(__file__), "models"))
