# 常時起動 VM で DropTime の取得・同期を動かすコンテナ（2026-12-13 から）。
# OS の PHP・Chrome に頼らず、ここで版を固定する（OS の更新で PHP が消えて取得が止まったため）。
# コードと var/ はコンテナに入れず、常時起動 VM のフォルダを同じパスで見せる（compose.yaml）。
FROM debian:trixie-slim

ENV DEBIAN_FRONTEND=noninteractive \
    TZ=America/Toronto \
    LANG=C.UTF-8

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      php8.4-cli php8.4-mysql php8.4-mbstring php8.4-curl php8.4-gd php8.4-intl php8.4-xml php8.4-zip php8.4-readline \
      poppler-utils chromium fonts-noto-core fonts-noto-cjk fonts-liberation \
      openssh-client rsync ca-certificates tzdata procps \
 && rm -rf /var/lib/apt/lists/*

# 取得のときに Chrome を開く（src/Evidence/HeadlessBrowser.php は DROPTIME_CHROME を見る）。
COPY chrome /usr/local/bin/droptime-chrome
RUN chmod 755 /usr/local/bin/droptime-chrome
ENV DROPTIME_CHROME=/usr/local/bin/droptime-chrome

# 常時起動 VM の利用者と同じ番号で動かす（var/ のファイルの持ち主を変えない）。
ARG APP_UID=1000
ARG APP_GID=1000
ARG APP_HOME=/home/app
RUN groupadd -g "$APP_GID" app && useradd -u "$APP_UID" -g "$APP_GID" -d "$APP_HOME" -m -s /bin/bash app
USER app
