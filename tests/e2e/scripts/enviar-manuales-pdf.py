#!/usr/bin/env python3
"""Envía los 4 manuales PDF más recientes desde admin@birriaelmuneco.com
hacia orlando@birriaelmuneco.com y orvigas@gmail.com sin imprimir secretos."""

import glob
import os
import re
import smtplib
import ssl
import sys
from email.message import EmailMessage

REPO_ROOT = os.path.abspath(os.path.join(os.path.dirname(__file__), '../../..'))
CREDS_FILE = os.path.join(REPO_ROOT, 'CREDENCIALES-PRODUCCION.txt')
PDF_DIR = os.path.join(REPO_ROOT, '.agents/docs/manuales/pdf')
RECIPIENTS = ['orlando@birriaelmuneco.com', 'orvigas@gmail.com']


def load_admin_smtp_creds() -> tuple[str, str]:
    with open(CREDS_FILE, encoding='utf-8') as f:
        text = f.read()
    m = re.search(
        r'\[Stalwart — Admin Técnico Permanente.*?Email\s*:\s*(\S+).*?Contraseña\s*:\s*(\S+)',
        text,
        re.S,
    )
    if not m:
        raise RuntimeError('No se encontraron credenciales de Stalwart en CREDENCIALES-PRODUCCION.txt')
    return m.group(1).strip(), m.group(2).strip()


def _semver_key(filepath: str) -> tuple[int, int, int]:
    m = re.search(r'-v(\d+)\.(\d+)\.(\d+)\.pdf$', os.path.basename(filepath))
    return (int(m.group(1)), int(m.group(2)), int(m.group(3))) if m else (0, 0, 0)


def find_latest_pdfs() -> list[str]:
    pdfs = []
    for role in ('Cajero', 'Repartidor', 'Gerente', 'Administrador'):
        matches = sorted(glob.glob(os.path.join(PDF_DIR, f'Manual-{role}-v*.pdf')), key=_semver_key)
        if not matches:
            raise FileNotFoundError(f'No se encontró Manual-{role}-v*.pdf en {PDF_DIR}')
        pdfs.append(matches[-1])
    return pdfs


def main() -> int:
    adm_email, adm_pw = load_admin_smtp_creds()
    pdfs = find_latest_pdfs()
    version_match = re.search(r'-(v\d+\.\d+\.\d+)\.pdf$', os.path.basename(pdfs[0]))
    version = version_match.group(1) if version_match else 'actualizada'

    msg = EmailMessage()
    msg['Subject'] = f'Birriería El Muñeco — Manuales de Usuario Actualizados ({version})'
    msg['From'] = f'Birriería El Muñeco Admin <{adm_email}>'
    msg['To'] = ', '.join(RECIPIENTS)
    msg.set_content(
        f"""Hola Orlando,

Se han actualizado los manuales de usuario de Birriería El Muñeco POS PWA ({version}) tras cambios recientes en el flujo de usuario.

Manuales adjuntos:
{chr(10).join(f'- {os.path.basename(p)}' for p in pdfs)}

Accesos rápidos:
- POS PWA:  https://pos.birriaelmuneco.com
- Landing:  https://birriaelmuneco.com
- Webmail:  https://webmail.birriaelmuneco.com

Saludos,
Sistema pos-birria
"""
    )

    for p in pdfs:
        with open(p, 'rb') as f:
            msg.add_attachment(f.read(), maintype='application', subtype='pdf', filename=os.path.basename(p))

    ctx = ssl.create_default_context()
    with smtplib.SMTP_SSL('mail.birriaelmuneco.com', 465, context=ctx, timeout=30) as s:
        s.login(adm_email, adm_pw)
        s.send_message(msg)

    print(f'MANUALES_ENVIADOS_OK ({version}): {[os.path.basename(p) for p in pdfs]} -> {", ".join(RECIPIENTS)}')
    return 0


if __name__ == '__main__':
    sys.exit(main())
