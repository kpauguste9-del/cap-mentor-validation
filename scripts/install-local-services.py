"""Installe les services utilisateur locaux, sans secret dans les unités.
Arrêter auparavant tout serveur manuel occupant 8082 ou 8765.
"""
from pathlib import Path
import subprocess

root = Path(__file__).resolve().parents[1]
units = Path.home() / '.config/systemd/user'
units.mkdir(parents=True, exist_ok=True)
# systemd accepte les espaces échappés dans WorkingDirectory.
working = str(root).replace('\\', '\\\\').replace(' ', '\\x20')
services = {
    'cap-mentor-engine': ('Moteur de conversation et voix',
        f'/bin/sh "{root}/services/cap-mentor-engine/start-local.sh"', ''),
    'cap-mentor-web': ('Application locale',
        '/usr/bin/php artisan serve --host=127.0.0.1 --port=8082 --no-reload',
        'Wants=cap-mentor-engine.service\nAfter=cap-mentor-engine.service\n'),
}
for name, (description, command, dependency) in services.items():
    (units / (name + '.service')).write_text(
        f'[Unit]\nDescription=Cap Mentor - {description}\nAfter=network-online.target\n{dependency}'
        f'\n[Service]\nType=simple\nWorkingDirectory={working}\nExecStart={command}\n'
        'Restart=on-failure\nRestartSec=5\nUMask=0077\n\n[Install]\nWantedBy=default.target\n'
    )
subprocess.run(['systemctl', '--user', 'daemon-reload'], check=True)
subprocess.run(['systemctl', '--user', 'enable', '--now',
                'cap-mentor-engine.service', 'cap-mentor-web.service'], check=True)
