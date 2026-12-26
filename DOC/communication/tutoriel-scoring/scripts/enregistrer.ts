// Enregistre la console, scène par scène, au rythme de la voix (public/genere/minutage.json).
// Usage : npx tsx scripts/enregistrer.ts <sources/app4/.output/public> [scène…]
// Sortie : public/genere/scene-N.mp4 et scene-N.json (repères : instants, touches, zones à montrer)
import { execFileSync } from "node:child_process";
import { mkdirSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import lucide from "@iconify-json/lucide/icons.json";
import { chromium, type Locator, type Page } from "playwright";
import {
  demarrer,
  fait,
  installer,
  MATCH_ID,
  PORT,
  STOCKAGE,
  type Situation,
} from "./demo";

const FENETRE = { width: 1280, height: 720 };
/** Fenêtre haute : tableau, saisie et effectifs tiennent ensemble à l'écran. */
const GRANDE_FENETRE = { width: 1680, height: 945 };
const LARGEUR_FILMEE = 2560; // plus que la vidéo (1920) : les agrandissements restent nets
const IMAGES_PAR_SECONDE = 30;
const CONSOLE = `http://127.0.0.1:${PORT}/admin2/games/${MATCH_ID}/scoring`;

/** Plan filmé à part, monté dans la scène 7. */
const TABLEAU = 71;
const DUREE_TABLEAU = 6;

type Phrase = { debut: number; duree: number };
type Scene = { numero: number; duree: number; phrases: Phrase[] };
type Zone = { x: number; y: number; width: number; height: number };
type Repere = { t: number; nom: string; zone?: Zone };

/** Outils d'une scène : attendre un instant de la voix, montrer, cliquer, taper. */
class Plateau {
  reperes: Repere[] = [];
  private depart = 0;
  private souris = { x: 1000, y: 690 };
  constructor(
    readonly page: Page,
    private readonly scene: Scene,
  ) {}

  partir() {
    this.depart = Date.now();
  }
  get t() {
    return (Date.now() - this.depart) / 1000;
  }
  async a(t: number) {
    await this.page.waitForTimeout(Math.max(0, (t - this.t) * 1000));
  }
  /** Début de la phrase n (à partir de 1), décalé de `plus` secondes. */
  async phrase(n: number, plus = 0) {
    await this.a(this.scene.phrases[n - 1].debut + plus);
  }

  async montrer(nom: string, cible?: Locator | Zone) {
    const zone =
      cible && "boundingBox" in cible
        ? ((await cible.boundingBox()) ?? undefined)
        : cible;
    if (cible && !zone) throw new Error(`« ${nom} » n'est pas à l'écran`);
    this.reperes.push({ t: this.t, nom, zone });
  }
  async aller(cible: Locator, duree = 600) {
    const b = await cible.boundingBox();
    if (!b) throw new Error("Cible hors écran : " + cible);
    const but = { x: b.x + b.width / 2, y: b.y + b.height / 2 };
    const de = this.souris;
    const debut = Date.now();
    for (let p = 0; p < 1; ) {
      p = Math.min(1, (Date.now() - debut) / duree);
      const e = p < 0.5 ? 4 * p ** 3 : 1 - (-2 * p + 2) ** 3 / 2;
      await this.page.mouse.move(
        de.x + (but.x - de.x) * e,
        de.y + (but.y - de.y) * e,
      );
      await this.page.waitForTimeout(12);
    }
    this.souris = but;
  }
  async cliquer(cible: Locator, duree = 600) {
    await this.aller(cible, duree);
    await this.page.waitForTimeout(120);
    await this.page.mouse.down();
    await this.page.waitForTimeout(90);
    await this.page.mouse.up();
  }
  async touche(touche: string) {
    this.reperes.push({ t: this.t, nom: `touche:${touche}` });
    await this.page.keyboard.press(touche);
  }
  bouton(nom: string | RegExp) {
    return this.page.getByRole("button", { name: nom }).first();
  }
  texte(texte: string) {
    return this.page.getByText(texte, { exact: true }).first();
  }
}

const BUTS_M1 = [fait("A", 3, "M1", "08:21"), fait("B", 4, "M1", "07:05")];
const BUTS_FIN_M1 = [
  ...BUTS_M1,
  fait("A", 7, "M1", "05:32"),
  fait("B", 9, "M1", "02:48", "J", "r_ht"),
];
const BUTS_M2 = [
  ...BUTS_FIN_M1,
  fait("B", 6, "M2", "07:40"),
  fait("A", 5, "M2", "04:58"),
];

type Jeu = {
  situation: Situation;
  url?: string;
  fenetre?: typeof FENETRE;
  /** Tableau de score : filmé dans sa fenêtre, alimentée par la console. */ tableau?: boolean;
  preparer?: (p: Plateau) => Promise<void>;
  jouer: (p: Plateau) => Promise<void>;
};

const deroulement = async (p: Plateau) => {
  await p.page.getByRole("tab", { name: "Déroulement" }).click();
};
const tableau = (p: Plateau) =>
  p.page.locator(".bg-black").filter({ hasText: "Rivebelle" }).first();

/** Tableau et panneau de saisie ensemble, dans la grande fenêtre. */
const SAISIE: Zone = { x: 170, y: 100, width: 1340, height: 770 };

const SCENES: Record<number, Jeu> = {
  1: {
    fenetre: GRANDE_FENETRE,
    situation: {
      statut: "ON",
      periode: "M2",
      reste: 192,
      enMarche: true,
      faits: BUTS_M2,
    },
    jouer: async (p) => {
      await p.montrer("tableau", tableau(p));
      await p.a(2);
      for (const touche of ["b", "7", "Enter", "Enter"]) {
        await p.page.keyboard.press(touche);
        await p.page.waitForTimeout(350);
      }
    },
  },
  2: {
    situation: { statut: "ATT", periode: null, incomplet: true },
    url: `http://127.0.0.1:${PORT}/admin2/games`,
    jouer: async (p) => {
      const scoring = p.page
        .locator('button[title="Scoring en ligne"]')
        .first();
      await p.phrase(1, 0.6);
      await p.montrer("scoring", scoring);
      await p.aller(scoring, 900);
      await p.phrase(1, 2.6);
      await p.cliquer(scoring, 100);
      await p.page.getByText("Recharger les présents").first().waitFor();
      await p.phrase(2, 0.2);
      const effectif = p.page.locator("table").nth(1);
      await p.montrer("effectif", effectif);
      const numero = effectif.locator("input").nth(4);
      await p.aller(numero, 800);
      await p.phrase(2, 4.2);
      const statut = effectif.locator('button[role="combobox"], select').nth(3);
      await p.cliquer(statut);
      await p.page.waitForTimeout(350);
      await p.cliquer(p.page.getByRole("option", { name: "Capitaine" }), 350);
      await p.phrase(3, -0.4);
      const tir = p.page
        .locator("label, div, span")
        .getByText("Chronométreur de tir", { exact: true })
        .last();
      const champ = p.page
        .getByRole("combobox", { name: "Chronométreur de tir" })
        .or(tir.locator("xpath=following::input[1]"))
        .first();
      await champ.scrollIntoViewIfNeeded();
      await p.montrer("officiels", champ);
      await p.cliquer(champ, 500);
      await p.page.keyboard.type("NOI", { delay: 90 });
      await p.cliquer(p.page.getByRole("option", { name: /NOISETIER/ }), 400);
      const enregistrer = p.bouton("Enregistrer");
      await enregistrer.scrollIntoViewIfNeeded();
      await p.cliquer(enregistrer, 500);
      await p.phrase(4, 0.1);
      await p.page.evaluate(() =>
        window.scrollTo({ top: 0, behavior: "smooth" }),
      );
      await p.page.waitForTimeout(500);
      await p.montrer(
        "prete",
        p.page.getByText(/Feuille de match prête/).first(),
      );
      await p.phrase(5, -0.6);
      await p.montrer("tout");
      await p.cliquer(p.page.getByRole("tab", { name: "Déroulement" }), 900);
    },
  },
  3: {
    situation: { statut: "ATT", periode: null },
    preparer: deroulement,
    jouer: async (p) => {
      const statut = p.bouton("En attente");
      await p.montrer("statut", statut);
      await p.phrase(1, 0.5);
      await p.cliquer(statut, 900);
      await p.phrase(2, 0);
      await p.montrer(
        "cotes",
        p.page.getByRole("alertdialog").locator("> div").last(),
      );
      await p.phrase(2, 1.2);
      await p.cliquer(p.bouton("Inverser"), 900);
      await p.phrase(2, 4);
      await p.cliquer(p.bouton("Les côtés sont bons"));
      await p.page.waitForTimeout(300);
      await p.montrer("tableau", tableau(p));
      await p.phrase(3, 1.3);
      await p.touche(" ");
      await p.phrase(3, 5.2);
      await p.touche(" ");
    },
  },
  4: {
    fenetre: GRANDE_FENETRE,
    situation: {
      statut: "ON",
      periode: "M1",
      reste: 344,
      enMarche: true,
      faits: BUTS_M1,
    },
    jouer: async (p) => {
      await p.montrer("saisie", SAISIE);
      await p.phrase(1, 1.3);
      await p.touche("b");
      await p.phrase(1, 2.3);
      await p.touche("7");
      await p.phrase(1, 3.9);
      await p.touche("Enter");
      await p.phrase(1, 4.6);
      await p.touche("Enter");
      await p.phrase(2, 1.4);
      await p.cliquer(p.bouton(/^Carton jaune/), 900);
      await p.phrase(3, 0.4);
      await p.montrer(
        "motifs",
        p.page
          .getByRole("alertdialog", { name: "Motif" })
          .locator("> div")
          .last(),
      );
      await p.phrase(3, 1.6);
      await p.cliquer(p.bouton("Accrochage"), 700);
      await p.montrer("saisie", SAISIE);
      await p.page.waitForTimeout(300);
      await p.cliquer(p.texte("CYGNE Yaël"), 700);
      await p.phrase(4, 0.2);
      await p.montrer(
        "temps",
        p.page.getByText("Temps du fait de jeu").first(),
      );
      await p.phrase(4, 2.6);
      const plus1 = p.page
        .getByRole("button", { name: "+1", exact: true })
        .first();
      await p.cliquer(plus1, 500);
      await p.page.waitForTimeout(250);
      await p.cliquer(plus1, 50);
      await p.phrase(4, 4.6);
      await p.cliquer(p.bouton(/^Enregistrer/), 500);
      await p.phrase(5, 0);
      await p.montrer("tableau", tableau(p));
    },
  },
  5: {
    situation: {
      statut: "ON",
      periode: "M1",
      reste: 251,
      enMarche: true,
      faits: BUTS_FIN_M1,
    },
    jouer: async (p) => {
      const b = (touche: string) =>
        p.page
          .locator("button", {
            has: p.page.locator(`kbd:text-is("${touche}")`),
          })
          .first();
      await p.montrer("commandes", tableau(p));
      for (const [nom, touche] of [
        ["gauche", "/"],
        ["droite", "*"],
        ["quarante", "-"],
        ["arret", "+"],
      ])
        await p.montrer(nom, b(touche));
      await p.phrase(1, 5.2);
      await p.touche("/");
      await p.phrase(1, 7);
      await p.touche("*");
      await p.phrase(2, 1.9);
      await p.touche("-");
      await p.phrase(3, 0.5);
      await p.touche("+");
    },
  },
  6: {
    fenetre: GRANDE_FENETRE,
    situation: {
      statut: "ON",
      periode: "M1",
      reste: 3.2,
      enMarche: true,
      faits: BUTS_FIN_M1,
    },
    jouer: async (p) => {
      await p.montrer("tableau", tableau(p));
      await p.phrase(1, 1);
      await p.a(3);
      const suivante = p
        .bouton("Période suivante")
        .or(p.page.getByTitle("Période suivante"))
        .first();
      await suivante.waitFor();
      await p.cliquer(suivante, 700);
      await p.phrase(2, -1.2);
      const ligne = p.page.locator("tr").filter({ hasText: "GOELAND" }).first();
      await p.montrer("tout");
      await ligne.evaluate((e) =>
        window.scrollBy({
          top: e.getBoundingClientRect().bottom - window.innerHeight + 60,
          behavior: "smooth",
        }),
      );
      await p.page.waitForTimeout(700);
      await p.montrer("ligne", ligne);
      await p.cliquer(ligne, 900);
    },
  },
  7: {
    fenetre: GRANDE_FENETRE,
    situation: {
      statut: "ON",
      periode: "M2",
      reste: 214,
      enMarche: true,
      faits: BUTS_M2,
    },
    jouer: async (p) => {
      await p.montrer("tout");
      await p.touche("/");
      p.reperes.pop(); // chrono de tir lancé pour l'affichage, sans touche à montrer
      await p.phrase(1, 0);
      await p.cliquer(p.bouton("Raccourcis"), 500);
      await p.page.waitForTimeout(250);
      await p.cliquer(
        p.page.getByRole("menuitem", { name: "Ouvrir le tableau de score" }),
        350,
      );
      await p.page.waitForTimeout(300);
      // Le tableau s'ouvre dans sa propre fenêtre : il est filmé à part (scène 71)
      await p.montrer("ouvrir");
      await p.phrase(2, -0.7);
      await p.page.keyboard.press("Escape");
      if (
        await p.page
          .getByRole("button", { name: "Annuler" })
          .first()
          .isVisible()
      )
        await p.page.getByRole("button", { name: "Annuler" }).first().click();
      await p.page.getByRole("tab", { name: "Paramètres" }).click();
      const option = p.page.getByRole("switch").first();
      await p.phrase(2, 0);
      await p.montrer("tirs", option);
      await p.cliquer(option, 600);
      await p.phrase(2, 1.6);
      await p.page.getByRole("tab", { name: "Déroulement" }).click();
      await p.montrer("boutonsTir", p.bouton(/^Tir/));
      await p.phrase(3, 0.2);
      await p.montrer("tout");
      await p.cliquer(p.bouton("En direct"), 700);
      await p.page.waitForTimeout(300);
      const seul = p.page.locator('[role^="menuitem"]', {
        hasText: "Score seul",
      });
      await p.montrer("mode", seul);
      await p.cliquer(seul, 500);
      await p.phrase(3, 2.6);
      await p.montrer("tableau", tableau(p));
    },
  },
  [TABLEAU]: {
    situation: {
      statut: "ON",
      periode: "M2",
      reste: 212,
      enMarche: true,
      faits: BUTS_M2,
    },
    tableau: true,
    jouer: async () => {},
  },
  8: {
    situation: {
      statut: "ON",
      periode: "M2",
      reste: 0,
      enMarche: false,
      faits: [...BUTS_M2, fait("A", 7, "M2", "01:12")],
    },
    jouer: async (p) => {
      await p.montrer("tableau", tableau(p));
      await p.phrase(1, 0.4);
      await p.cliquer(p.bouton(/^Clore le match/), 1000);
      await p.page.waitForTimeout(350);
      const fenetre = p.page.locator("table", { hasText: "Score affiché" });
      await p.montrer("cloture", fenetre);
      await p.phrase(2, 0.2);
      await p.aller(p.page.locator('input[type="time"]'), 800);
      await p.phrase(2, 1.9);
      await p.cliquer(
        p.page
          .getByRole("button", { name: "Clore le match", exact: true })
          .last(),
        600,
      );
    },
  },
};

const CURSEUR = `
  .demo-curseur{position:fixed;z-index:2147483647;left:0;top:0;width:30px;height:30px;pointer-events:none;filter:drop-shadow(0 2px 3px rgba(0,0,0,.6))}
  .demo-clic{position:fixed;z-index:2147483646;width:44px;height:44px;margin:-22px 0 0 -22px;border-radius:50%;border:4px solid #69b9e6;pointer-events:none;animation:demo-clic .45s ease-out forwards}
  @keyframes demo-clic{from{transform:scale(.3);opacity:1}to{transform:scale(1.3);opacity:0}}`;

const decor = ({
  css,
  stockage,
}: {
  css: string;
  stockage: Record<string, string>;
}) => {
  if (!sessionStorage.getItem("demo")) {
    for (const [cle, valeur] of Object.entries(stockage))
      localStorage.setItem(cle, valeur);
    sessionStorage.setItem("demo", "1");
  }
  // La console s'ouvre dans un autre onglet : on reste dans celui qui est filmé
  window.open = (url) => {
    if (!String(url).includes("scoreboard")) location.href = String(url);
    return null;
  };
  window.addEventListener("DOMContentLoaded", () => {
    const style = document.createElement("style");
    style.textContent = css;
    document.head.appendChild(style);
    const fleche = document.createElement("div");
    fleche.className = "demo-curseur";
    fleche.innerHTML =
      '<svg viewBox="0 0 24 24" width="30" height="30"><path d="M4 2l15 12-7 .8 4 7-3 1.6-3.9-7.1L4 21z" fill="#fff" stroke="#1e1e1c" stroke-width="1.4" stroke-linejoin="round"/></svg>';
    const position = JSON.parse(
      sessionStorage.getItem("souris") ?? "[1000,690]",
    );
    fleche.style.transform = `translate(${position[0] - 5}px,${position[1] - 3}px)`;
    document.body.appendChild(fleche);
    document.addEventListener(
      "mousemove",
      (e) => {
        fleche.style.transform = `translate(${e.clientX - 5}px,${e.clientY - 3}px)`;
        sessionStorage.setItem(
          "souris",
          JSON.stringify([e.clientX, e.clientY]),
        );
      },
      true,
    );
    document.addEventListener(
      "mousedown",
      (e) => {
        const onde = document.createElement("div");
        onde.className = "demo-clic";
        onde.style.left = e.clientX + "px";
        onde.style.top = e.clientY + "px";
        document.body.appendChild(onde);
        setTimeout(() => onde.remove(), 500);
      },
      true,
    );
  });
};

/** Le match commence à 14 h 00 : l'horloge de la console doit donner une fin de match plausible. */
const fuseauDuMatch = () => {
  const maintenant = new Date();
  const heure = maintenant.getUTCMinutes() < 40 ? 15 : 14;
  const decalage = heure - maintenant.getUTCHours();
  return `Etc/GMT${decalage > 0 ? "-" : "+"}${Math.abs(decalage)}`; // signe inversé dans ces noms de fuseau
};

const filmer = async (scene: Scene, dossier: string) => {
  const jeu = SCENES[scene.numero];
  const fenetre = jeu.fenetre ?? FENETRE;
  const hauteurFilmee = (LARGEUR_FILMEE * fenetre.height) / fenetre.width;
  const images = `recordings/scene-${scene.numero}`;
  rmSync(images, { recursive: true, force: true });
  mkdirSync(images, { recursive: true });
  // CHROMIUM_PATH : navigateur déjà installé, si celui de Playwright manque
  const navigateur = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH,
    args: ["--lang=fr-FR"],
    env: { ...process.env, LANGUAGE: "fr", LANG: "fr_FR.UTF-8" },
  });
  try {
    const contexte = await navigateur.newContext({
      viewport: fenetre,
      deviceScaleFactor: LARGEUR_FILMEE / fenetre.width,
      locale: "fr-FR",
      timezoneId: fuseauDuMatch(),
    });
    await contexte.addCookies([
      { name: "i18n_redirected", value: "fr", url: `http://127.0.0.1:${PORT}` },
    ]);
    await contexte.addInitScript(decor, { css: CURSEUR, stockage: STOCKAGE });
    const page = await contexte.newPage();
    page.setDefaultTimeout(8000);
    // Quelques icônes viennent du service Iconify : servies depuis le paquet npm, sans appel extérieur
    await contexte.route("https://api.iconify.design/lucide.json*", (route) => {
      const noms =
        new URL(route.request().url()).searchParams.get("icons")?.split(",") ??
        [];
      const icons = Object.fromEntries(
        noms.map((n) => [n, lucide.icons[n as keyof typeof lucide.icons]]),
      );
      return route.fulfill({
        json: { prefix: "lucide", width: 24, height: 24, icons },
        headers: { "Access-Control-Allow-Origin": "*" },
      });
    });
    page.on("requestfailed", (r) => {
      if (!r.url().includes("mercure"))
        console.warn(
          `  scène ${scene.numero}, requête perdue :`,
          r.url().slice(0, 200),
        );
    });
    page.on("pageerror", (e) =>
      console.warn(`  scène ${scene.numero} :`, e.message),
    );
    installer(jeu.situation);
    await page.goto(jeu.url ?? CONSOLE);
    await page
      .getByText(/Rivebelle/)
      .filter({ visible: true })
      .first()
      .waitFor();
    const plateau = new Plateau(page, scene);
    await jeu.preparer?.(plateau);
    await page.waitForTimeout(500);

    let filmee = page;
    if (jeu.tableau) {
      filmee = await contexte.newPage();
      await filmee.goto(
        `http://127.0.0.1:${PORT}/admin2/games/${MATCH_ID}/scoreboard`,
      );
      await filmee.getByText("Rivebelle").waitFor();
      await filmee.addStyleTag({ content: ".demo-curseur{display:none}" });
      await page.keyboard.press("/"); // chrono de tir en marche sur le tableau
      await filmee.waitForTimeout(1200);
    }
    const cdp = await contexte.newCDPSession(filmee);
    const instants: number[] = [];
    cdp.on("Page.screencastFrame", ({ data, metadata, sessionId }) => {
      writeFileSync(
        `${images}/${String(instants.length).padStart(5, "0")}.jpg`,
        Buffer.from(data, "base64"),
      );
      instants.push(metadata.timestamp ?? Date.now() / 1000);
      void cdp.send("Page.screencastFrameAck", { sessionId });
    });
    await cdp.send("Page.startScreencast", {
      format: "jpeg",
      quality: 95,
      maxWidth: LARGEUR_FILMEE,
      maxHeight: hauteurFilmee,
    });
    plateau.partir();
    const depart = Date.now() / 1000;
    try {
      await jeu.jouer(plateau);
      await plateau.a(scene.duree);
    } catch (e) {
      await page.screenshot({ path: `recordings/echec-${scene.numero}.png` });
      throw new Error(
        `Scène ${scene.numero} à ${plateau.t.toFixed(1)} s : ${(e as Error).message}`,
      );
    }
    await cdp.send("Page.stopScreencast");

    // Chaque image reste affichée jusqu'à la suivante ; la première couvre le tout début
    const liste = instants.map((t, i) => {
      const debut = i === 0 ? depart : t;
      const fin = instants[i + 1] ?? depart + scene.duree;
      return `file '${String(i).padStart(5, "0")}.jpg'\nduration ${Math.max(0.001, fin - debut).toFixed(4)}`;
    });
    writeFileSync(
      `${images}/liste.txt`,
      liste.join("\n") +
        `\nfile '${String(instants.length - 1).padStart(5, "0")}.jpg'\n`,
    );
    execFileSync(process.env.FFMPEG_PATH ?? "ffmpeg", [
      "-v",
      "error",
      "-y",
      "-f",
      "concat",
      "-i",
      `${images}/liste.txt`,
      "-vf",
      `fps=${IMAGES_PAR_SECONDE},scale=${LARGEUR_FILMEE}:${hauteurFilmee}`,
      "-t",
      String(scene.duree),
      "-c:v",
      "libx264",
      "-crf",
      "15",
      "-g",
      "15",
      "-pix_fmt",
      "yuv420p",
      "-movflags",
      "faststart",
      `public/genere/scene-${scene.numero}.mp4`,
    ]);
    writeFileSync(
      `public/genere/scene-${scene.numero}.json`,
      JSON.stringify({ fenetre, reperes: plateau.reperes }, null, 1),
    );
    console.log(
      `Scène ${scene.numero} : ${instants.length} images en ${scene.duree} s`,
    );
  } finally {
    await navigateur.close();
  }
};

(async () => {
  const [dossier, ...choix] = process.argv.slice(2);
  if (!dossier)
    throw new Error(
      "Indiquer le dossier de la console construite (sources/app4/.output/public)",
    );
  const minutage: Scene[] = JSON.parse(
    readFileSync("public/genere/minutage.json", "utf8"),
  );
  minutage.push({ numero: TABLEAU, duree: DUREE_TABLEAU, phrases: [] });
  const arreter = await demarrer(dossier);
  try {
    for (const scene of minutage.filter(
      (s) => choix.length === 0 || choix.includes(String(s.numero)),
    ))
      await filmer(scene, dossier);
  } finally {
    arreter();
  }
})().catch((e) => {
  console.error(e);
  process.exit(1);
});
