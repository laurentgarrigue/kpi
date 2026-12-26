// Données du montage : minutage de la voix, repères des enregistrements, textes à l'écran (SCENARIO.md)
import minutage from "../public/genere/minutage.json";
import scene1 from "../public/genere/scene-1.json";
import scene2 from "../public/genere/scene-2.json";
import scene3 from "../public/genere/scene-3.json";
import scene4 from "../public/genere/scene-4.json";
import scene5 from "../public/genere/scene-5.json";
import scene6 from "../public/genere/scene-6.json";
import scene7 from "../public/genere/scene-7.json";
import scene8 from "../public/genere/scene-8.json";

export type Phrase = {
  texte: string;
  fichier: string;
  debut: number;
  duree: number;
};
export type SceneMinutee = {
  numero: number;
  titre: string;
  duree: number;
  phrases: Phrase[];
};
export type Zone = { x: number; y: number; width: number; height: number };
export type Repere = { t: number; nom: string; zone?: Zone };
export type Enregistrement = {
  fenetre: { width: number; height: number };
  reperes: Repere[];
};

export const SCENES: SceneMinutee[] = minutage;
export const ENREGISTREMENTS = [
  scene1,
  scene2,
  scene3,
  scene4,
  scene5,
  scene6,
  scene7,
  scene8,
] as Enregistrement[];

/** Agrandissement du plan quand un repère est montré ; un repère absent d'ici ne bouge pas le cadre. */
export const AGRANDISSEMENTS: Record<string, number> = {
  tout: 1,
  tableau: 1.5,
  saisie: 1.22,
  scoring: 1.7,
  effectif: 1.7,
  officiels: 1.7,
  prete: 1,
  statut: 1.5,
  cotes: 1.6,
  motifs: 1.7,
  temps: 1.7,
  commandes: 1.85,
  ligne: 1.3,
  tirs: 1.8,
  boutonsTir: 1.7,
  mode: 1.6,
  cloture: 1.5,
};

/** Texte à l'écran : à partir de la phrase indiquée (numéro à partir de 1), décalé de `plus` secondes. */
export type Etiquette = {
  phrase: number;
  plus?: number;
  duree?: number;
  texte: string;
};
export const ETIQUETTES: Record<number, Etiquette[]> = {
  2: [
    { phrase: 1, texte: "Matchs › Scoring, ou QR code" },
    { phrase: 2, texte: "Compositions" },
    { phrase: 3, texte: "Officiels" },
    { phrase: 4, texte: "Feuille de match prête" },
  ],
  3: [{ phrase: 1, texte: "En attente → En cours" }],
  4: [
    { phrase: 3, texte: "Motif obligatoire" },
    { phrase: 5, texte: "Pénalité : 2 min" },
  ],
  6: [
    { phrase: 1, texte: "» : période suivante" },
    { phrase: 2, texte: "Une erreur ? Cliquez la ligne" },
  ],
  7: [
    { phrase: 1, texte: "Tableau de score" },
    { phrase: 2, texte: "Tirs et arrêts" },
    { phrase: 3, texte: "Score seul" },
  ],
  8: [{ phrase: 1, plus: 1.8, duree: 4, texte: "Score affiché = buts saisis" }],
};

/** Commandes du chrono de tir : zone entourée et légende, montrées avec leur touche (scène 5). */
export const COMMANDES_TIR = [
  { zone: "gauche", touche: "/", legende: "60 s à gauche" },
  { zone: "droite", touche: "*", legende: "60 s à droite" },
  { zone: "quarante", touche: "-", legende: "40 s" },
  { zone: "arret", touche: "+", legende: "arrêt" },
];
