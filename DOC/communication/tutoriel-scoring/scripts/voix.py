"""Voix off de synthèse, lue depuis SCENARIO.md (le texte n'existe qu'à cet endroit).

Usage : python scripts/voix.py <dossier du modèle vits-piper-fr_FR-siwis-medium>
Sortie : public/genere/voix/<scène>-<phrase>.wav et public/genere/minutage.json
"""
import json
import re
import sys
from pathlib import Path

import numpy as np
import soundfile
from piper_tts import PiperVoice, SynthesisConfig

RACINE = Path(__file__).resolve().parent.parent
SORTIE = RACINE / "public" / "genere"
VITESSE = 0.88
SILENCE_DEBUT = 0.8  # secondes avant la première phrase d'une scène
SILENCE_FIN = 1.2
SILENCE_PHRASE_MIN = 0.35  # en dessous, la voix ne tient pas dans la durée écrite au script
SILENCE_PHRASE_MAX = 2.0
DUREE_MAX = 180
# Une phrase est coupée devant ces mots : sous-titres plus courts, image calée sur chaque partie.
COUPES = r"(?<=\.) (?=[A-ZÀ-Ý])|(?<=,) (?=compter les tirs)|(?<=,) (?=ou tenir le score)"

# Ce que la voix doit dire quand l'orthographe la trompe ; les sous-titres gardent le texte du script.
PRONONCIATION = {
    "KPI": "K P I",
    "QR code": "Q R code",
    "kayak-polo.info": "kayak-polo point info",
    "coachs": "kôtches",
    "touche plus": "touche plusse",
    "Tapez B,": "Tapez bé,",
}


def scenes():
    script = (RACINE / "SCENARIO.md").read_text(encoding="utf-8")
    for bloc in re.findall(r"^### \d+\. .*?(?=^##)", script + "\n##", re.S | re.M):
        titre, *bornes = re.match(r"### \d+\. (.*?) \((\d+):(\d+) – (\d+):(\d+)\)", bloc).groups()
        m1, s1, m2, s2 = map(int, bornes)
        voix = re.search(r"\*\*Voix\*\* : « (.*) »", bloc, re.S).group(1)
        voix = re.sub(r"\s+", " ", voix)
        yield titre, (m2 - m1) * 60 + s2 - s1, re.split(COUPES, voix)


def sans_silence(son, taux):
    """Retire les blancs que le modèle ajoute au début et à la fin."""
    forts = np.flatnonzero(np.abs(son) > 0.01)
    marge = int(0.05 * taux)
    return son[max(0, forts[0] - marge):forts[-1] + marge]


def main(modele):
    tts = PiperVoice.load(next(modele.glob("*.onnx")))
    taux = tts.config.sample_rate
    reglages = SynthesisConfig(length_scale=1 / VITESSE)
    (SORTIE / "voix").mkdir(parents=True, exist_ok=True)
    minutage = []
    for numero, (titre, duree, phrases) in enumerate(scenes(), 1):
        sons = []
        for texte in phrases:
            dit = texte
            for ecrit, oral in PRONONCIATION.items():
                dit = dit.replace(ecrit, oral)
            son = np.concatenate([m.audio_float_array for m in tts.synthesize(dit, reglages)])
            sons.append(sans_silence(son, taux))
        parole = sum(len(son) for son in sons) / taux
        silence = (duree - SILENCE_DEBUT - SILENCE_FIN - parole) / max(1, len(sons) - 1)
        if silence < SILENCE_PHRASE_MIN:
            sys.exit(f"Scène {numero} : la voix dure {parole:.1f} s, trop pour {duree} s")
        silence = min(silence, SILENCE_PHRASE_MAX)
        t = SILENCE_DEBUT
        lignes = []
        for i, (texte, son) in enumerate(zip(phrases, sons), 1):
            nom = f"{numero}-{i}.wav"
            soundfile.write(SORTIE / "voix" / nom, son, taux)
            lignes.append({"texte": texte, "fichier": f"genere/voix/{nom}", "debut": round(t, 2), "duree": round(len(son) / taux, 2)})
            t += len(son) / taux + silence
        minutage.append({"numero": numero, "titre": titre, "duree": duree, "phrases": lignes})
    total = sum(s["duree"] for s in minutage)
    (SORTIE / "minutage.json").write_text(json.dumps(minutage, ensure_ascii=False, indent=2), encoding="utf-8")
    for s in minutage:
        print(f'{s["numero"]}. {s["titre"]} : {s["duree"]} s')
        for p in s["phrases"]:
            print(f'   {p["debut"]:6.2f} +{p["duree"]:5.2f}  {p["texte"]}')
    print(f"Total : {total:.1f} s")
    if total > DUREE_MAX:
        sys.exit(f"Trop long : {DUREE_MAX} s au maximum")


main(Path(sys.argv[1]).resolve())
