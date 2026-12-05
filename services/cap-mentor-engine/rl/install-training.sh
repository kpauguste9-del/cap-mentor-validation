#!/bin/sh
set -eu
rl_runtime="${CAP_MENTOR_RL_RUNTIME:-$HOME/cap-mentor-runtime/rl-venv}"
python3 -m venv --without-pip "$rl_runtime"
python3 -m pip --python "$rl_runtime/bin/python" install 'torch==2.15.0+cpu' --index-url https://download.pytorch.org/whl/cpu
python3 -m pip --python "$rl_runtime/bin/python" install -r "$(dirname "$0")/requirements-training.txt"
printf 'Environnement CPU prêt : %s/bin/python. Aucun entraînement ni fournisseur activé.\n' "$rl_runtime"
