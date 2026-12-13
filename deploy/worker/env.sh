# deploy/worker/up・run が読む。compose.yaml に渡すパスと、秘密の置き場所（リポジトリの外）。
WORKER_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
COMPOSE_ENV=(
  "DROPTIME_DIR=$(cd "$WORKER_DIR/../.." && pwd)"
  "DROPTIME_HOME=$HOME"
  "DROPTIME_UID=$(id -u)"
  "DROPTIME_GID=$(id -g)"
  "DROPTIME_SECRETS=${DROPTIME_SECRETS:-$HOME/.config/droptime-worker}"
)
# docker は sudo で使う（利用者を docker グループに入れない）。
compose() { sudo -n env "${COMPOSE_ENV[@]}" docker compose -f "$WORKER_DIR/compose.yaml" "$@"; }
