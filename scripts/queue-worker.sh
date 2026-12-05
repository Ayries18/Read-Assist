#!/usr/bin/env bash
#
# Menjalankan queue worker produksi dengan proc_open diaktifkan.
#
# Sebagian host cPanel menonaktifkan proc_open lewat disable_functions. Edge TTS
# memanggil Python `edge-tts` lewat Symfony\Process, yang membutuhkan proc_open.
# Flag -d hanya berlaku untuk proses worker ini; fungsi berbahaya lain tetap
# dinonaktifkan. Provider `edge` sengaja tidak fallback ke suara laki-laki, jadi
# menjalankan `php artisan queue:work` tanpa flag ini akan menggagalkan audio.
#
# Pemakaian:
#   bash scripts/queue-worker.sh
#   bash scripts/queue-worker.sh --tries=1
#
set -euo pipefail

cd "$(dirname "$0")/.."

exec php \
  -d disable_functions=exec,passthru,shell_exec,system,popen,pcntl_exec,dl \
  artisan queue:work --sleep=1 --tries=1 "$@"
