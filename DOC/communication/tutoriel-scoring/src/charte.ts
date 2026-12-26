import {
  cancelRender,
  continueRender,
  delayRender,
  staticFile,
} from "remotion";

// Raleway (charte FFCK) : police variable embarquée, copiée depuis kpi-layer
export const POLICE = "Raleway";
const attente = delayRender("Chargement de Raleway");
new FontFace(
  POLICE,
  `url(${staticFile("fonts/raleway-latin-wght-normal.woff2")}) format("woff2")`,
  { weight: "100 900" },
)
  .load()
  .then((police) => {
    document.fonts.add(police);
    continueRender(attente);
  })
  .catch((erreur) => cancelRender(erreur));

// Charte FFCK, univers Compétition
export const BLEU = "#69b9e6";
export const BLEU_FONCE = "#357b9c";
export const ROUGE = "#c94a4c";
export const NOIR = "#1e1e1c";
export const GRIS = "#c6c7c7";
