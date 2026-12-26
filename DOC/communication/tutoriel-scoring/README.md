# Tutoriel vidéo : la console de scoring

Vidéo de 2 min 50 (1920×1080, 30 images/s), voix de synthèse et sous-titres français incrustés.
Le script de référence est [SCENARIO.md](SCENARIO.md) : la voix, les sous-titres et le minutage en sont tirés.

La console filmée est la vraie, compilée depuis `sources/app4`. Elle dialogue avec un faux serveur
(`scripts/demo.ts`) qui ne sert qu'un match fictif : aucun compte, aucune base, aucun nom réel.

## Refaire la vidéo

Depuis ce dossier, avec Node, Python 3 et `ffmpeg` :

```bash
# 1. Outils (une fois)
npm install
npx playwright install chromium
python3 -m venv recordings/venv && recordings/venv/bin/pip install piper-tts
curl -L https://github.com/k2-fsa/sherpa-onnx/releases/download/tts-models/vits-piper-fr_FR-siwis-medium.tar.bz2 \
  | tar -xj -C recordings

# 2. Voix et minutage, après toute retouche de SCENARIO.md
recordings/venv/bin/python scripts/voix.py recordings/vits-piper-fr_FR-siwis-medium

# 3. Console compilée (dans sources/app4 : `npx nuxt generate`), puis filmée
npm run enregistrer -- ../../../sources/app4/.output/public        # toutes les scènes
npm run enregistrer -- ../../../sources/app4/.output/public 4 71   # ou certaines (71 : tableau de score de la scène 7)

# 4. Montage
npm run dev      # aperçu
npm run render   # out/tutoriel-brut.mp4
ffmpeg -i out/tutoriel-brut.mp4 -c:v copy -af loudnorm=I=-16:TP=-1.5:LRA=11 -ar 48000 \
  -c:a aac -b:a 160k -movflags +faststart out/tutoriel-scoring-fr.mp4   # volume égalisé
```

Changer le script décale la voix : refaire l'étape 2, puis filmer à nouveau les scènes touchées.
Un mot mal prononcé se corrige dans `PRONONCIATION` (`scripts/voix.py`), sans toucher aux sous-titres.

## Ce qui est versionné

La recette seulement. `public/genere/`, `recordings/` et `out/` sont ignorés par git ; la vidéo finale se range
hors du dépôt, comme les Reels ([GUIDE_PRODUCTION.md](../visuels/GUIDE_PRODUCTION.md)).

## Crédits

Voix : [Piper](https://github.com/OHF-Voice/piper1-gpl), modèle `fr_FR-siwis-medium`, entraîné sur le corpus SIWIS
(CC BY 4.0). **La licence impose de citer SIWIS** : la mention figure sur le carton final, ne pas la retirer.
