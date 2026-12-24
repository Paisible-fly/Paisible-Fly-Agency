# Tutoriel Tombola Visa

Vidéo Remotion qui explique comment remplir le formulaire du Jeu Tombola Visa.

## Prérequis

- Node.js 20 ou plus
- Python 3 avec `edge-tts` (`python3 -m pip install edge-tts`)
- `ffmpeg` et `ffprobe`

## Commandes

```bash
npm install
npm run audio
npm run preview
npm run render
```

- `npm run audio` génère les 6 voix off en français et mesure leur durée.
- `npm run preview` ouvre Remotion Studio.
- `npm run render` exporte `out/tutoriel-tombola-visa.mp4` en 1920×1080, avec l'audio.

Pour le format vertical 9:16 :

```bash
npm run render:vertical
```

## Voix

Par défaut, la synthèse utilise Edge TTS, sans clé, avec `fr-FR-DeniseNeural`.
Vous pouvez choisir `fr-FR-HenriNeural` dans `.env` :

```bash
VOICEOVER_VOICE=fr-FR-HenriNeural
```

Si `ELEVENLABS_API_KEY` est présent dans `.env`, le script utilise ElevenLabs.
Copiez `.env.example` vers `.env` pour partir de ces réglages.
