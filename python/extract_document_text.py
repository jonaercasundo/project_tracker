#!/usr/bin/env python3
"""Extract text from a PDF or image using the project's local OCR tools."""

import json
import os
import shutil
import sys

import pytesseract
from PIL import Image

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from extractor import extract_pdf


def configure_tesseract():
    configured = os.environ.get("TESSERACT_CMD")
    windows_path = r"C:\Program Files\Tesseract-OCR\tesseract.exe"
    command = configured or (windows_path if os.path.exists(windows_path) else shutil.which("tesseract"))
    if command:
        pytesseract.pytesseract.tesseract_cmd = command


def main(path, mime_type):
    configure_tesseract()
    if mime_type == "application/pdf":
        result = extract_pdf(path, os.path.basename(path))
        text = "\n\n".join(page.get("text", "") for page in result.get("pages_detail", []))
    else:
        with Image.open(path) as image:
            image.thumbnail((5000, 5000))
            text = pytesseract.image_to_string(image.convert("RGB"))

    print(json.dumps({"text": text[:100000]}))


if __name__ == "__main__":
    if len(sys.argv) != 3:
        print("Usage: extract_document_text.py <path> <mime_type>", file=sys.stderr)
        sys.exit(2)
    try:
        main(sys.argv[1], sys.argv[2])
    except Exception as exception:
        print(str(exception), file=sys.stderr)
        sys.exit(1)
