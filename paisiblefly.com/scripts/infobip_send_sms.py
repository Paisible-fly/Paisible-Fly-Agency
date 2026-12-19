#!/usr/bin/env python3
"""
Envoi d'un SMS de test via l'API Infobip.

Installation :
    pip install requests

Usage :
    python infobip_send_sms.py --to 243800000000 --text "Bonjour depuis Paisible Fly"

Variables d'environnement (recommandé) :
    INFOBIP_BASE_URL
    INFOBIP_API_KEY
    INFOBIP_SENDER
"""

from __future__ import annotations

import argparse
import json
import os
import re
import sys

try:
    import requests
except ImportError:
    print("Installez les dépendances : pip install requests", file=sys.stderr)
    sys.exit(1)

# Valeurs par défaut — définir INFOBIP_API_KEY dans l’environnement (ne pas committer la clé)
DEFAULT_BASE_URL = os.getenv("INFOBIP_BASE_URL", "8vvjqd.api.infobip.com")
DEFAULT_API_KEY = os.getenv("INFOBIP_API_KEY", "")
DEFAULT_SENDER = os.getenv("INFOBIP_SENDER", "PaisibleFly")


def normalize_base_url(url: str) -> str:
    url = (url or "").strip()
    url = re.sub(r"^https?://", "", url, flags=re.I)
    return url.rstrip("/")


def normalize_phone(raw: str) -> str:
    s = re.sub(r"[^\d+]", "", (raw or "").strip())
    s = s.lstrip("+")
    s = re.sub(r"\D", "", s)
    return s


def send_sms(
    to: str,
    text: str,
    *,
    base_url: str = DEFAULT_BASE_URL,
    api_key: str = DEFAULT_API_KEY,
    sender: str = DEFAULT_SENDER,
) -> dict:
    base = normalize_base_url(base_url)
    phone = normalize_phone(to)
    message = (text or "").strip()
    if not base or not api_key:
        raise ValueError(
            "Base URL et API Key requis. Exemple : "
            "set INFOBIP_API_KEY=votre_cle  (Windows) "
            "ou export INFOBIP_API_KEY=votre_cle  (Linux/Mac)"
        )
    if len(phone) < 8:
        raise ValueError("Numéro de téléphone invalide.")
    if not message:
        raise ValueError("Message vide.")

    url = f"https://{base}/sms/2/text/advanced"
    payload = {
        "messages": [
            {
                "from": sender or "PaisibleFly",
                "destinations": [{"to": phone}],
                "text": message,
            }
        ]
    }
    headers = {
        "Authorization": f"App {api_key}",
        "Content-Type": "application/json",
        "Accept": "application/json",
    }
    resp = requests.post(url, headers=headers, json=payload, timeout=30)
    try:
        data = resp.json()
    except Exception:
        data = {"raw": resp.text}

    if not resp.ok:
        raise RuntimeError(f"Infobip HTTP {resp.status_code}: {json.dumps(data, ensure_ascii=False)}")

    return data


def main() -> int:
    parser = argparse.ArgumentParser(description="Envoyer un SMS via Infobip")
    parser.add_argument("--to", required=True, help="Numéro destinataire (ex. 243800000000)")
    parser.add_argument(
        "--text",
        default="Test SMS Paisible Fly – Agency via Infobip.",
        help="Contenu du SMS",
    )
    parser.add_argument("--from-name", default=DEFAULT_SENDER, help="Expéditeur (sender)")
    parser.add_argument("--base-url", default=DEFAULT_BASE_URL, help="Base URL Infobip")
    parser.add_argument("--api-key", default=DEFAULT_API_KEY, help="API Key Infobip")
    args = parser.parse_args()

    try:
        result = send_sms(
            args.to,
            args.text,
            base_url=args.base_url,
            api_key=args.api_key,
            sender=args.from_name,
        )
    except Exception as exc:
        print(f"Échec : {exc}", file=sys.stderr)
        return 1

    print("SMS envoyé.")
    print(json.dumps(result, indent=2, ensure_ascii=False))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
