nfo-plot-summarizer (Docker)
============================

This is a simple partly vibe-coded plot summarizer that uses an LLM to improve excessive plots in mediacenter media metadata (`.nfo` files). An example usage is when you download media from YouTube and just want to have a few sentences of information instead of all the bloat and hashtags that are often added to the video description.

**NOTE:** This is mostly for personal use but I can start maintaining it if somebody wants it. I only let a clonker generate something like this if I can make it myself too.

### Features

- Monitors a media folder for `.nfo` XML files
- Uses an LLM model (Default: `t5-small`) to summarize plots (CPU only for now)
- Remembers what plots have already been summarized (sqlite DB + in the nfo file itself)
- Only loads the model into memory when needed
- Works with Jellyfin

### Roadmap / Todo

- Lower resource usage
- Setup user permissions
- Improve Timezone support
- Add GPU support
- Don't throw an exception when dir does not exist, just wait for it silently

### Docker image

```
docker run -d \
    --name nfo-plot-summarizer \
    --restart unless-stopped \
    -e SLEEP_TIME=300 \
    -e LLM_MODEL=t5-small \
    -v /path/to/media:/media \
    yanikore/nfo-plot-summarizer
```

### Docker compose

```
services:
  nfo-plot-summarizer:
    image: yanikore/nfo-plot-summarizer
    container_name: nfo-plot-summarizer
    environment:
      - SLEEP_TIME=300
      - LLM_MODEL=t5-small
    volumes:
      - /path/to/media:/media
    restart: unless-stopped
```

### Docker build

```
docker build -t yanikore/nfo-plot-summarizer .
docker push yanikore/nfo-plot-summarizer
```

### License

MIT