FROM python:3.13.18-slim-bookworm AS base
ENV PYTHONUNBUFFERED=1 PYTHONDONTWRITEBYTECODE=1
WORKDIR /worker
COPY requirements.txt constraints.txt ./
RUN pip install --no-cache-dir -c constraints.txt -r requirements.txt

FROM base AS test
COPY requirements-dev.txt ./
RUN pip install --no-cache-dir -c constraints.txt -r requirements-dev.txt
COPY pytest.ini ./
COPY duellab_worker ./duellab_worker
COPY tests ./tests
CMD ["pytest", "-q"]

FROM base AS runtime
RUN useradd --no-create-home --uid 1000 worker
COPY duellab_worker ./duellab_worker
USER worker
CMD ["python", "-m", "duellab_worker"]
