// Match de démonstration et fausse api2 : la vraie console tourne dans le navigateur, seules ses données sont fictives.
// Équipes, joueurs et officiels sont inventés. Aucune base, aucun appel à un serveur KPI.
import { createServer, type ServerResponse } from "node:http";
import { existsSync, readFileSync } from "node:fs";
import { extname, join } from "node:path";

/** Un port par processus : plusieurs scènes peuvent être filmées en même temps. */
export const PORT = Number(process.env.PORT ?? 8099);
export const MATCH_ID = 1;
const EQUIPE_A = "Rivebelle I";
const EQUIPE_B = "Clairmont I";
const DUREE_PERIODE = 600;

type Fait = {
  uid: string;
  period: string;
  tpsJeu: string;
  code: string;
  player: string;
  number: number;
  team: string;
  reason: string;
  nom: string;
  prenom: string;
};
/** Situation du match au début d'une scène. */
export type Situation = {
  statut: "ATT" | "ON" | "END";
  periode: string | null;
  /** Secondes restantes au chrono, et s'il tourne. */
  reste?: number;
  enMarche?: boolean;
  faits?: Fait[];
  /** Capitaine B et chronométreur de tir absents : à compléter dans Paramètres. */
  incomplet?: boolean;
};

const joueur = (
  matric: number,
  numero: number,
  nom: string,
  prenom: string,
  capitaine = "-",
) => ({ matric, numero, nom, prenom, capitaine });
// Le n° 7 n'existe que dans l'équipe A : la console ne demande pas laquelle (scène 4).
const A = [
  joueur(101, 1, "LOUTRE", "Alex"),
  joueur(102, 2, "HERON", "Camille"),
  joueur(103, 3, "CASTOR", "Sacha", "C"),
  joueur(104, 5, "MARTINET", "Charlie"),
  joueur(107, 7, "GOELAND", "Maxime"),
  joueur(108, 8, "SAUMON", "Eden"),
];
const B = [
  joueur(201, 1, "TRITON", "Noa"),
  joueur(202, 2, "BROCHET", "Lou"),
  joueur(203, 3, "MOUETTE", "Andrea"),
  joueur(204, 4, "ROSEAU", "Morgan", "C"),
  joueur(205, 6, "GARDON", "Robin"),
  joueur(206, 9, "CYGNE", "Yaël"),
];

let numeroFait = 0;
export const fait = (
  team: "A" | "B",
  number: number,
  period: string,
  tpsJeu: string,
  code = "B",
  reason = "",
): Fait => {
  const j = (team === "A" ? A : B).find((x) => x.numero === number);
  if (!j) throw new Error(`Pas de n° ${number} dans l'équipe ${team}`);
  return {
    uid: `demo${++numeroFait}`,
    period,
    tpsJeu,
    code,
    player: String(j.matric),
    number,
    team,
    reason,
    nom: j.nom,
    prenom: j.prenom,
  };
};

let situation: Situation = { statut: "ATT", periode: null };
let depuis = 0;
export const installer = (s: Situation) => {
  situation = s;
  depuis = Date.now();
};

const buts = (team: string) =>
  (situation.faits ?? []).filter((f) => f.team === team && f.code === "B")
    .length;
const secondesDuJour = (ms: number) => (ms / 1000) % 86400;

const match = (id = MATCH_ID, extra = {}) => ({
  id,
  idJournee: 1,
  numeroOrdre: 12,
  dateMatch: "2027-04-10",
  heureMatch: "14:00",
  libelle: "",
  terrain: "1",
  validation: "N",
  publication: "O",
  type: "C",
  imprime: "N",
  coeffA: 1,
  coeffB: 1,
  statut: situation.statut,
  periode: situation.periode,
  scoreA: String(buts("A")),
  scoreB: String(buts("B")),
  scoreDetailA: null,
  scoreDetailB: null,
  idEquipeA: 11,
  equipeA: EQUIPE_A,
  idEquipeB: 12,
  equipeB: EQUIPE_B,
  codeCompetition: "DEMO",
  competitionStatut: "ON",
  phase: "Poule A",
  niveau: 1,
  etape: 1,
  lieu: "Démonstration",
  libelleJournee: null,
  soustitre2: null,
  codeTypeclt: "CHPT",
  authorized: true,
  arbitrePrincipal: "ORME Dominique",
  matricArbitrePrincipal: 0,
  arbitreSecondaire: "FRENE Claude",
  matricArbitreSecondaire: 0,
  secretaire: "TILLEUL Jo",
  chronometre: "SAULE Ariel",
  timeshoot: situation.incomplet ? "" : "NOISETIER Lee",
  ligne1: "ERABLE Gwen",
  ligne2: "CEDRE Mika",
  ...extra,
});

const competition = {
  code: "DEMO",
  libelle: "Compétition de démonstration",
  soustitre: null,
  soustitre2: null,
  titreActif: true,
  enActif: false,
  codeTypeclt: "CHPT",
  codeRef: "DEMO",
  groupeLibelle: "Démonstration",
};

const reponse = (
  methode: string,
  chemin: string,
  params: URLSearchParams,
): unknown => {
  if (methode !== "GET") return { success: true };
  const autres = { statut: "ATT", periode: null, scoreA: null, scoreB: null };
  const routes: Record<string, () => unknown> = {
    "/admin/games": () => ({
      games: [
        match(),
        match(2, {
          ...autres,
          numeroOrdre: 13,
          heureMatch: "14:40",
          idEquipeA: 13,
          equipeA: "Port-Azur II",
          idEquipeB: 14,
          equipeB: "Valbrume I",
        }),
        match(3, {
          ...autres,
          numeroOrdre: 14,
          heureMatch: "15:20",
          equipeB: "Port-Azur II",
        }),
        match(4, {
          ...autres,
          numeroOrdre: 15,
          heureMatch: "16:00",
          idEquipeA: 14,
          equipeA: "Valbrume I",
        }),
      ],
      total: 4,
      page: 1,
      totalPages: 1,
      phaseLibelle: false,
      dates: ["2027-04-10"],
    }),
    "/admin/games/journees": () => ({
      journees: [
        {
          id: 1,
          codeCompetition: "DEMO",
          phase: "Poule A",
          etape: 1,
          dateDebut: "2027-04-10",
          lieu: "Démonstration",
          type: "C",
          codeTypeclt: "CHPT",
          authorized: true,
        },
      ],
    }),
    [`/admin/games/${MATCH_ID}`]: () => match(),
    [`/admin/games/${MATCH_ID}/current`]: () => ({ id: MATCH_ID }),
    "/admin/filters/seasons": () => ({
      seasons: [{ code: "2027", active: true }],
      activeSeason: "2027",
    }),
    "/admin/filters/competitions": () => ({
      season: "2027",
      groups: [
        {
          section: 1,
          sectionLabel: "Démonstration",
          competitions: [competition],
        },
      ],
    }),
    "/admin/filters/events": () => ({ events: [] }),
    [`/admin/matches/${MATCH_ID}/players`]: () => ({
      players:
        params.get("teamCode") === "A"
          ? A
          : B.map((j) => (situation.incomplet ? { ...j, capitaine: "-" } : j)),
    }),
    [`/admin/scoring/events/${MATCH_ID}`]: () => ({
      events: situation.faits ?? [],
    }),
    [`/admin/scoring/shots/${MATCH_ID}`]: () => ({ shots: [] }),
    [`/admin/scoring/state/${MATCH_ID}`]: () => ({
      exists: situation.statut !== "ATT",
      statut: situation.statut,
      periode: situation.periode ?? undefined,
      scoreA: buts("A"),
      scoreB: buts("B"),
      activeSource: "MANUAL",
      sidesStart: situation.statut === "ATT" ? null : "A_LEFT",
      sidesOverrides: [],
      clocks: [],
      mercureUrl: `http://127.0.0.1:${PORT}/mercure`,
      mercureToken: "",
      topicBase: "/demo",
    }),
    [`/admin/scoring/gameTimer/${MATCH_ID}`]: () => ({
      action:
        situation.reste === undefined
          ? null
          : situation.enMarche
            ? "run"
            : "stop",
      startTime: DUREE_PERIODE - (situation.reste ?? DUREE_PERIODE),
      startTimeServer: secondesDuJour(depuis),
      maxTime: DUREE_PERIODE,
      nowServer: secondesDuJour(Date.now()),
    }),
    [`/admin/scoring/officials/${MATCH_ID}/suggest`]: () => ({
      team: "Valbrume I",
      items: [
        { group: "team", value: "NOISETIER Lee (301)", label: "NOISETIER Lee" },
        { group: "team", value: "PEUPLIER Val (302)", label: "PEUPLIER Val" },
      ],
    }),
  };
  const route = routes[chemin];
  if (!route)
    console.warn("  sans réponse de démonstration :", methode, chemin);
  return route?.() ?? {};
};

const TYPES: Record<string, string> = {
  ".html": "text/html",
  ".js": "text/javascript",
  ".css": "text/css",
  ".json": "application/json",
  ".png": "image/png",
  ".svg": "image/svg+xml",
  ".woff2": "font/woff2",
};

/** Sert la console construite (`dossier` = .output/public) sous /admin2/ et la fausse api2 sous /api2/. */
export const demarrer = (dossier: string) =>
  new Promise<() => void>((pret) => {
    const json = (res: ServerResponse, corps: unknown) => {
      res.writeHead(200, { "Content-Type": "application/json" });
      res.end(JSON.stringify(corps));
    };
    const serveur = createServer((req, res) => {
      const url = new URL(req.url ?? "/", `http://127.0.0.1:${PORT}`);
      if (url.pathname === "/mercure") {
        res.writeHead(200, {
          "Content-Type": "text/event-stream",
          "Cache-Control": "no-cache",
        });
        res.write(": ok\n\n");
        return;
      }
      if (url.pathname.startsWith("/api2/"))
        return json(
          res,
          reponse(req.method ?? "GET", url.pathname.slice(5), url.searchParams),
        );
      // La console lit ses adresses au démarrage (DEPLOYMENT_ZERO_DOWNTIME.md, lot L2) : pas de construction spéciale
      if (url.pathname === "/admin2/runtime-config.json") {
        const ici = `http://127.0.0.1:${PORT}`;
        return json(res, {
          api2BaseUrl: `${ici}/api2`,
          legacyBaseUrl: ici,
          app2BaseUrl: ici,
          publicSiteUrl: ici,
          matomoUrl: "",
          matomoSiteId: "",
          appEnv: "production",
        });
      }
      const fichier = join(
        dossier,
        decodeURIComponent(url.pathname).replace(/^\/admin2/, ""),
      );
      if (extname(fichier) && existsSync(fichier)) {
        res.writeHead(200, {
          "Content-Type": TYPES[extname(fichier)] ?? "application/octet-stream",
        });
        return res.end(readFileSync(fichier));
      }
      if (extname(fichier)) return res.writeHead(404).end();
      res.writeHead(200, { "Content-Type": "text/html" });
      res.end(readFileSync(join(dossier, "200.html")));
    });
    serveur.listen(PORT, "127.0.0.1", () =>
      pret(() => {
        serveur.closeAllConnections();
        serveur.close();
      }),
    );
  });

const base64url = (o: unknown) =>
  Buffer.from(JSON.stringify(o)).toString("base64url");
const maintenant = Math.floor(Date.now() / 1000);
/** Session fictive « Table de marque » posée dans le stockage du navigateur (jeton non signé, aucun serveur ne le lit). */
export const STOCKAGE: Record<string, string> = {
  kpi_admin_token: `${base64url({ alg: "none" })}.${base64url({ iat: maintenant, exp: maintenant + 86400 })}.demo`,
  kpi_admin_user: JSON.stringify({
    id: 1,
    code: "demo",
    name: "Table de marque",
    firstname: "Démo",
    profile: 9,
    filters: {
      seasons: null,
      competitions: null,
      clubs: null,
      events: null,
      journees: null,
    },
  }),
  kpi_admin_mandates: "[]",
  kpi_admin_effective_profile: "9",
  kpi_admin_work_season: "2027",
  kpi_admin_work_type: "all",
  kpi_admin_work_page_competition_all: "DEMO",
  "nuxt-color-mode-admin4": "dark",
};
