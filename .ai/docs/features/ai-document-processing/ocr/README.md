# PDF & Image Text Extraction

Production-ready document OCR and text extraction for YAFFA.

## Features

✅ Extract text from PDFs with native text
✅ Extract text from images (JPG, PNG) via OCR
✅ Multiple deployment modes (binary, Docker, cloud)
✅ Automatic fallback to Vision API
✅ 24 passing tests, zero breaking changes

⚠️ Scanned PDF OCR fallback is not yet implemented (tracked as pending MVP gap)

## Quick Start

**1. Choose deployment mode:**

| Mode           | Use Case                 | Latency | Setup                          |
| -------------- | ------------------------ | ------- | ------------------------------ |
| **Binary**     | Local dev / custom setup | 2-5s    | Install Tesseract on host      |
| **Docker**     | Production               | 3-8s    | Enable in docker-compose.yml   |
| **Cloud Only** | Fallback / simple        | 5-15s   | Vision API only (no Tesseract) |

**2. Configure environment:**

```env
# Option A: Binary mode (local Tesseract)
TESSERACT_ENABLED=TRUE
TESSERACT_MODE=binary
TESSERACT_PATH=/usr/bin/tesseract

# Option B: Docker mode (HTTP sidecar)
TESSERACT_ENABLED=TRUE
TESSERACT_MODE=http
TESSERACT_HTTP_HOST=tesseract
TESSERACT_HTTP_PORT=8888

# Option C: Cloud only (no Tesseract)
TESSERACT_ENABLED=FALSE
```

## Further Reading

- **Technical Reference** → [`REFERENCE.md`](./REFERENCE.md) - Architecture and testing

## Deployment Options

### Binary Mode (Development)

Install Tesseract locally:

```bash
# Ubuntu/Debian
sudo apt-get install tesseract-ocr
# Install language packs as needed, e.g.:
sudo apt-get install tesseract-ocr-eng tesseract-ocr-fra

# macOS
brew install tesseract

# Verify
tesseract --version
```

### Docker Mode (Production)

Enable Tesseract service in `docker-compose.yml`:

```yaml
# Uncomment the tesseract dependency in app service:
depends_on:
  tesseract:
    condition: service_healthy

# Uncomment the tesseract service (or remove profile)
tesseract:
  image: franky1/tesseract-ocr:5.5.2
  # ... full config in docker-compose.yml
```

Then start:

```bash
docker-compose up -d
```

### Cloud Only Mode

No Tesseract needed - all OCR via Vision API:

```env
TESSERACT_ENABLED=FALSE
```

Requires an AI provider with a model that can read images, and with Vision AI enabled, in the user's AI settings.

## How It Works

```
Upload document / Load from Google Drive
    ↓
    ↓
TextExtractionService detects file type
    ↓
┌─ PDF → Extract native text
├─ Image → the engine chosen for the "Read images" task, or if none is chosen:
│          Tesseract OCR → fallback to Vision API (whichever available and enabled)
└─ Text → Read directly
    ↓
Return extracted text for further processing
```

If Tesseract is unavailable, extraction falls back to the default AI provider when it can read images; otherwise processing fails with a clear OCR-related error.

If the user chose Tesseract or a provider for the "Read images" AI task, there is no fallback: only that engine is used, and the document fails if it fails. With Tesseract chosen, images are never sent to an AI provider. They stay on the server as long as Tesseract itself runs there: with `TESSERACT_MODE=http`, they are sent to `TESSERACT_HTTP_HOST`.

An empty answer from an AI provider is not a failure, even if the user chose that provider, as an image may contain no text. The image is skipped without an error, and processing continues with the text of the document's other files. The document fails only if none of its files has any text.
