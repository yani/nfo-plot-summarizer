# Use Debian-based PHP slim image for compatibility with pre-built PyTorch wheels
FROM php:8.4-cli

# Install Python, pip, and SQLite
RUN apt-get update && apt-get install -y --no-install-recommends \
    python3 \
    python3-pip \
    python3-venv \
    sqlite3 \
    && rm -rf /var/lib/apt/lists/*

# Set up a virtual environment for Python
RUN python3 -m venv /opt/venv
ENV PATH="/opt/venv/bin:$PATH"

# Install CPU-only PyTorch, Transformers, and SentencePiece
RUN pip install --no-cache-dir torch --index-url https://download.pytorch.org/whl/cpu \
    && pip install --no-cache-dir "transformers<5.0.0" sentencepiece

WORKDIR /app

# Copy application scripts
COPY monitor.php /app/
COPY summarize.py /app/

# Environment Variables
ENV PLOT_SUMMARIZE_INSTRUCTION="Summarize the following plot. Keep it simple and straight to the point but don't make it too general. Try to limit it to 5 easily readable sentences."
ENV MEDIA_DIR="/media"
ENV LLM_MODEL="t5-small"

# Define where HuggingFace should save the model, and disable spammy download bars
ENV HF_HOME="/app/cache"
ENV HF_HUB_DISABLE_PROGRESS_BARS=1
RUN mkdir -p /app/cache

# Start the PHP monitoring daemon
CMD ["php", "/app/monitor.php"]