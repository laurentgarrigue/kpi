import {
  AbsoluteFill,
  Audio,
  Easing,
  Img,
  interpolate,
  OffthreadVideo,
  Sequence,
  spring,
  staticFile,
  useCurrentFrame,
  useVideoConfig,
} from "remotion";
import { BLEU, BLEU_FONCE, GRIS, NOIR, POLICE, ROUGE } from "./charte";
import {
  AGRANDISSEMENTS,
  COMMANDES_TIR,
  ENREGISTREMENTS,
  ETIQUETTES,
  type Enregistrement,
  type Phrase,
  SCENES,
  type SceneMinutee,
} from "./scenes";

export const DUREE_TOTALE = SCENES.reduce(
  (somme, scene) => somme + scene.duree,
  0,
);

// L'écran : bandeau de titre, console filmée, sous-titres
const CADRE = { x: 200, y: 104, width: 1520, height: 855 };
const FONDU = 0.3;

const borne = { extrapolateLeft: "clamp", extrapolateRight: "clamp" } as const;
const useSeconde = () => useCurrentFrame() / useVideoConfig().fps;
/** 0 → 1 à partir de l'instant `t` (secondes). */
const useArrivee = (t: number) => {
  const frame = useCurrentFrame();
  const { fps } = useVideoConfig();
  return spring({
    frame: frame - t * fps,
    fps,
    config: { damping: 200 },
    durationInFrames: 0.5 * fps,
  });
};
/** Visible entre deux instants, avec fondus. */
const presence = (s: number, debut: number, fin: number, fondu = FONDU) =>
  interpolate(s, [debut, debut + fondu, fin - fondu, fin], [0, 1, 1, 0], borne);

/** Centre du plan et agrandissement à l'instant `s`, d'après les repères de l'enregistrement. */
const cadrage = ({ fenetre, reperes }: Enregistrement, s: number) => {
  const plein = { x: fenetre.width / 2, y: fenetre.height / 2, z: 1 };
  let plan = plein;
  for (const { t, nom, zone } of reperes) {
    const z = AGRANDISSEMENTS[nom];
    if (z === undefined || t > s) continue;
    // Le plan ne sort jamais de l'image filmée
    const demiL = fenetre.width / z / 2;
    const demiH = fenetre.height / z / 2;
    const vers = zone
      ? {
          x: Math.min(
            fenetre.width - demiL,
            Math.max(demiL, zone.x + zone.width / 2),
          ),
          y: Math.min(
            fenetre.height - demiH,
            Math.max(demiH, zone.y + zone.height / 2),
          ),
          z,
        }
      : plein;
    // Un plan posé dès l'ouverture n'est pas animé
    const p =
      t < 0.3
        ? 1
        : interpolate(s, [t, t + 0.7], [0, 1], {
            ...borne,
            easing: Easing.inOut(Easing.cubic),
          });
    plan = {
      x: plan.x + (vers.x - plan.x) * p,
      y: plan.y + (vers.y - plan.y) * p,
      z: plan.z + (vers.z - plan.z) * p,
    };
  }
  return plan;
};

/** La console filmée, cadrée sur ce que dit la voix ; `children` se pose dans les coordonnées de la console. */
const Console: React.FC<{
  numero: number;
  largeur: number;
  children?: React.ReactNode;
}> = ({ numero, largeur, children }) => {
  const s = useSeconde();
  const enregistrement = ENREGISTREMENTS[numero - 1];
  const { fenetre } = enregistrement;
  const { x, y, z } = cadrage(enregistrement, s);
  const echelle = largeur / fenetre.width;
  return (
    <div
      style={{
        position: "absolute",
        width: fenetre.width,
        height: fenetre.height,
        transformOrigin: "0 0",
        transform: `scale(${echelle * z}) translate(${fenetre.width / z / 2 - x}px, ${fenetre.height / z / 2 - y}px)`,
      }}
    >
      <OffthreadVideo
        src={staticFile(`genere/scene-${numero}.mp4`)}
        muted
        style={{ width: "100%", height: "100%" }}
      />
      {children}
    </div>
  );
};

const SousTitres: React.FC<{ phrases: Phrase[] }> = ({ phrases }) => {
  const s = useSeconde();
  const phrase = phrases.find(
    (p) => s >= p.debut - 0.1 && s < p.debut + p.duree + 0.35,
  );
  if (!phrase) return null;
  return (
    <div
      style={{
        position: "absolute",
        left: 130,
        right: 130,
        top: CADRE.y + CADRE.height,
        bottom: 0,
        display: "flex",
        alignItems: "center",
        justifyContent: "center",
        textAlign: "center",
        textWrap: "balance",
        fontSize: 38,
        fontWeight: 600,
        lineHeight: 1.22,
        color: "white",
      }}
    >
      {phrase.texte}
    </div>
  );
};

const Bandeau: React.FC<{ scene: SceneMinutee }> = ({ scene }) => {
  const s = useSeconde();
  const etiquettes = ETIQUETTES[scene.numero] ?? [];
  const instants = etiquettes.map(
    (e) => scene.phrases[e.phrase - 1].debut + (e.plus ?? 0),
  );
  return (
    <div
      style={{
        position: "absolute",
        left: CADRE.x,
        width: CADRE.width,
        top: 8,
        height: CADRE.y - 8,
        display: "flex",
        alignItems: "center",
        justifyContent: "space-between",
        color: "white",
      }}
    >
      <div
        style={{
          display: "flex",
          alignItems: "center",
          gap: 20,
          fontSize: 38,
          fontWeight: 700,
        }}
      >
        <div
          style={{
            width: 56,
            height: 56,
            borderRadius: 28,
            backgroundColor: ROUGE,
            display: "flex",
            alignItems: "center",
            justifyContent: "center",
            fontWeight: 800,
            fontFeatureSettings: '"lnum"',
          }}
        >
          {scene.numero - 1}
        </div>
        {scene.titre}
      </div>
      {etiquettes.map((e, i) => (
        <div
          key={e.texte}
          style={{
            position: "absolute",
            right: 0,
            padding: "8px 26px",
            borderRadius: 14,
            backgroundColor: BLEU,
            color: NOIR,
            fontSize: 36,
            fontWeight: 800,
            fontFeatureSettings: '"lnum"',
            opacity: presence(
              s,
              instants[i],
              instants[i + 1] ??
                (e.duree ? instants[i] + e.duree : scene.duree + 1),
              0.2,
            ),
          }}
        >
          {e.texte}
        </div>
      ))}
    </div>
  );
};

const NOMS_TOUCHES: Record<string, string> = {
  " ": "Espace",
  Enter: "↵",
  b: "B",
};

const Touche: React.FC<{ nom: string; opacity: number }> = ({
  nom,
  opacity,
}) => (
  <div
    style={{
      minWidth: 84,
      height: 84,
      padding: "0 22px",
      borderRadius: 16,
      backgroundColor: "white",
      borderBottom: `9px solid ${GRIS}`,
      color: NOIR,
      display: "flex",
      alignItems: "center",
      justifyContent: "center",
      fontSize: 50,
      fontWeight: 800,
      // Raleway n'a pas la flèche d'Entrée, et ses signes sont petits
      fontFamily: "Arial, 'Liberation Sans', sans-serif",
      opacity,
      transform: `scale(${interpolate(opacity, [0, 1], [1.35, 1])})`,
    }}
  >
    {NOMS_TOUCHES[nom] ?? nom}
  </div>
);

/** Touches pressées dans l'enregistrement, affichées en grand au même instant. */
const Touches: React.FC<{ numero: number }> = ({ numero }) => {
  const s = useSeconde();
  const TENUE = 1.6;
  const pressees = ENREGISTREMENTS[numero - 1].reperes
    .filter((r) => r.nom.startsWith("touche:"))
    .map((r) => ({ t: r.t, nom: r.nom.slice("touche:".length) }));
  // Une suite rapide (B 7 ↵ ↵) reste affichée ensemble ; dans la scène du chrono de tir, chaque touche a sa légende
  const suites: (typeof pressees)[] = [];
  for (const touche of pressees) {
    const suite = suites[suites.length - 1];
    if (numero === 4 && suite) suite.push(touche);
    else suites.push([touche]);
  }
  return (
    <>
      {suites.map((suite, i) => {
        const fin = Math.min(
          suite[suite.length - 1].t + TENUE,
          suites[i + 1]?.[0].t ?? Infinity,
        );
        const visible = presence(s, suite[0].t - 0.1, fin, 0.12);
        if (visible === 0) return null;
        const legende =
          numero === 5
            ? COMMANDES_TIR.find((c) => c.touche === suite[0].nom)?.legende
            : undefined;
        return (
          <div
            key={suite[0].t}
            style={{
              position: "absolute",
              // Chrono de tir : les boutons sont en bas du plan, la légende passe en haut
              ...(numero === 5
                ? { left: 36, top: 36 }
                : { right: 36, bottom: 36 }),
              padding: 22,
              borderRadius: 28,
              backgroundColor: "rgba(30,30,28,0.92)",
              border: `3px solid ${BLEU}`,
              display: "flex",
              alignItems: "center",
              gap: 18,
              opacity: visible,
              color: "white",
              fontSize: 46,
              fontWeight: 800,
              fontFeatureSettings: '"lnum"',
            }}
          >
            {suite.map((touche) => (
              <Touche
                key={touche.t}
                nom={touche.nom}
                opacity={interpolate(
                  s,
                  [touche.t - 0.1, touche.t + 0.05],
                  [0, 1],
                  borne,
                )}
              />
            ))}
            {legende ? (
              <span style={{ paddingRight: 10 }}>{legende}</span>
            ) : null}
          </div>
        );
      })}
    </>
  );
};

/** Entoure une à une les commandes du chrono de tir, juste avant que leur touche soit pressée. */
const CommandesTir: React.FC = () => {
  const s = useSeconde();
  const { reperes } = ENREGISTREMENTS[4];
  return (
    <>
      {COMMANDES_TIR.map(({ zone: nom, touche }) => {
        const zone = reperes.find((r) => r.nom === nom)?.zone;
        const t = reperes.find((r) => r.nom === `touche:${touche}`)?.t;
        if (!zone || t === undefined)
          throw new Error(`Commande « ${nom} » absente de l'enregistrement`);
        return (
          <div
            key={nom}
            style={{
              position: "absolute",
              left: zone.x - 6,
              top: zone.y - 6,
              width: zone.width + 12,
              height: zone.height + 12,
              borderRadius: 12,
              border: `4px solid ${ROUGE}`,
              boxSizing: "border-box",
              opacity: presence(s, t - 0.9, t + 1.1, 0.2),
            }}
          />
        );
      })}
    </>
  );
};

const LARGEUR_FEUILLE = 2574;
const HAUTEUR_FEUILLE = 1820;

/** Coin de la feuille de marque avec le QR code du match (scène 2). */
const VignetteQr: React.FC<{ debut: number; fin: number }> = ({
  debut,
  fin,
}) => {
  const s = useSeconde();
  return (
    <div
      style={{
        position: "absolute",
        right: 40,
        bottom: 40,
        width: 640,
        height: 400,
        borderRadius: 18,
        overflow: "hidden",
        border: `6px solid ${BLEU}`,
        backgroundColor: "white",
        boxShadow: "0 20px 60px rgba(0,0,0,0.7)",
        opacity: presence(s, debut, fin),
      }}
    >
      <Img
        src={staticFile("feuille-de-marque-vierge.png")}
        style={{
          position: "absolute",
          width: LARGEUR_FEUILLE * 0.72,
          left: -1180,
          top: -885,
        }}
      />
      <Img
        src={staticFile("qr-guide.png")}
        style={{
          position: "absolute",
          left: 474,
          top: 147,
          width: 118,
          height: 118,
        }}
      />
      <div
        style={{
          position: "absolute",
          left: 462,
          top: 135,
          width: 142,
          height: 142,
          borderRadius: 14,
          border: `6px solid ${ROUGE}`,
          boxSizing: "border-box",
          opacity: interpolate(s, [debut + 0.5, debut + 0.8], [0, 1], borne),
        }}
      />
    </div>
  );
};

// Signatures dessinées, volontairement illisibles : elles n'imitent personne
const SIGNATURES = [
  {
    x: 1545,
    d: "M0 60 C20 0 40 5 30 55 S60 90 75 35 S100 10 105 60 S150 70 190 30",
  },
  {
    x: 1815,
    d: "M0 40 C30 90 45 80 50 20 S80 10 78 65 S120 60 125 30 S160 80 200 45",
  },
  {
    x: 2085,
    d: "M0 65 L35 10 L60 70 L85 20 C110 90 130 70 140 40 S180 30 205 60",
  },
];
const LONGUEUR_TRAIT = 520;

const Feuille: React.FC = () => {
  const s = useSeconde();
  const p = useArrivee(0);
  return (
    <AbsoluteFill
      style={{ backgroundColor: NOIR, overflow: "hidden", opacity: p }}
    >
      <div
        style={{
          position: "absolute",
          width: LARGEUR_FEUILLE,
          height: HAUTEUR_FEUILLE,
          left: -1050,
          top: -905,
          transform: `rotate(-1.5deg) scale(${interpolate(s, [0, 3], [1, 1.04])})`,
          transformOrigin: "70% 85%",
          boxShadow: "0 0 80px rgba(0,0,0,0.8)",
        }}
      >
        <Img
          src={staticFile("feuille-de-marque-vierge.png")}
          style={{ width: "100%" }}
        />
        <svg
          viewBox={`0 0 ${LARGEUR_FEUILLE} ${HAUTEUR_FEUILLE}`}
          style={{ position: "absolute", inset: 0 }}
        >
          {SIGNATURES.map((signature, i) => (
            <path
              key={signature.x}
              d={signature.d}
              transform={`translate(${signature.x} 1505)`}
              fill="none"
              stroke="#1d3f94"
              strokeWidth={5}
              strokeLinecap="round"
              strokeDasharray={LONGUEUR_TRAIT}
              strokeDashoffset={interpolate(
                s,
                [0.2 + i * 0.45, 0.75 + i * 0.45],
                [LONGUEUR_TRAIT, 0],
                borne,
              )}
            />
          ))}
        </svg>
      </div>
    </AbsoluteFill>
  );
};

const Fond: React.FC = () => {
  const avancement = useSeconde() / DUREE_TOTALE;
  return (
    <AbsoluteFill style={{ backgroundColor: NOIR }}>
      <div
        style={{
          height: 8,
          width: `${avancement * 100}%`,
          background: `linear-gradient(90deg, ${BLEU_FONCE}, ${BLEU})`,
        }}
      />
    </AbsoluteFill>
  );
};

const Accroche: React.FC<{ scene: SceneMinutee }> = ({ scene }) => {
  const s = useSeconde();
  const t = scene.phrases[1].debut - 0.4;
  const titre = useArrivee(t);
  return (
    <AbsoluteFill>
      <Console numero={1} largeur={1920} />
      <AbsoluteFill
        style={{
          backgroundColor: NOIR,
          opacity: interpolate(s, [t, t + 0.5], [0, 0.88], borne),
        }}
      />
      <AbsoluteFill
        style={{
          alignItems: "center",
          justifyContent: "center",
          textAlign: "center",
          color: "white",
          opacity: titre,
          transform: `translateY(${interpolate(titre, [0, 1], [50, 0])}px)`,
        }}
      >
        <div
          style={{
            fontSize: 44,
            fontWeight: 800,
            color: BLEU,
            letterSpacing: "0.06em",
            textTransform: "uppercase",
          }}
        >
          Table de marque
        </div>
        <div
          style={{
            fontSize: 128,
            fontWeight: 800,
            lineHeight: 1.08,
            marginTop: 24,
            fontFeatureSettings: '"lnum"',
          }}
        >
          La console de scoring
          <br />
          <span style={{ color: BLEU }}>en 3 minutes</span>
        </div>
      </AbsoluteFill>
      <AbsoluteFill
        style={{
          top: 930,
          height: 150,
          background: `linear-gradient(transparent, ${NOIR} 40%)`,
        }}
      />
    </AbsoluteFill>
  );
};

const CartonFinal: React.FC = () => {
  const titre = useArrivee(0);
  const adresse = useArrivee(0.4);
  return (
    <AbsoluteFill
      style={{
        backgroundColor: NOIR,
        alignItems: "center",
        justifyContent: "center",
        color: "white",
        textAlign: "center",
      }}
    >
      <div style={{ fontSize: 112, fontWeight: 800, opacity: titre }}>
        Le guide complet
      </div>
      <div
        style={{
          marginTop: 44,
          padding: "22px 48px",
          borderRadius: 24,
          backgroundColor: BLEU,
          color: NOIR,
          fontSize: 62,
          fontWeight: 800,
          opacity: adresse,
        }}
      >
        kayak-polo.info
      </div>
      <div
        style={{
          marginTop: 34,
          fontSize: 52,
          fontWeight: 700,
          color: BLEU,
          opacity: adresse,
        }}
      >
        Guides KPI › Table de marque
      </div>
      <div
        style={{
          position: "absolute",
          bottom: 150,
          fontSize: 24,
          fontWeight: 500,
          color: GRIS,
        }}
      >
        Match, équipes et joueurs fictifs · Voix de synthèse Piper, corpus SIWIS
        (CC BY 4.0)
      </div>
    </AbsoluteFill>
  );
};

/** Plans qui remplacent la console à un moment de la scène. */
const Inserts: React.FC<{ scene: SceneMinutee }> = ({ scene }) => {
  const { fps } = useVideoConfig();
  const image = (s: number) => Math.round(s * fps);
  const debut = (phrase: number) => scene.phrases[phrase - 1].debut;
  if (scene.numero === 7) {
    const ouverture =
      (ENREGISTREMENTS[6].reperes.find((r) => r.nom === "ouvrir")?.t ?? 0) +
      0.7;
    return (
      <Sequence
        from={image(ouverture)}
        durationInFrames={image(debut(2) - 0.1 - ouverture)}
      >
        <OffthreadVideo
          src={staticFile("genere/scene-71.mp4")}
          muted
          style={{ width: "100%", height: "100%" }}
        />
      </Sequence>
    );
  }
  return null;
};

const Scene: React.FC<{ scene: SceneMinutee }> = ({ scene }) => {
  const s = useSeconde();
  const { fps } = useVideoConfig();
  const { numero, duree, phrases } = scene;
  const image = (t: number) => Math.round(t * fps);
  // Dernière scène : la feuille papier, puis le carton final prennent tout l'écran
  const carton = phrases[2] ? phrases[2].debut - 0.3 : 0;
  const feuille = carton - 2.1;
  return (
    <AbsoluteFill
      style={{ opacity: presence(s, numero === 1 ? -1 : 0, duree) }}
    >
      {numero === 1 ? (
        <Accroche scene={scene} />
      ) : (
        <>
          <Bandeau scene={scene} />
          <div
            style={{
              position: "absolute",
              left: CADRE.x,
              top: CADRE.y,
              width: CADRE.width,
              height: CADRE.height,
              overflow: "hidden",
              borderRadius: 18,
              boxShadow: `0 0 0 3px ${BLEU_FONCE}`,
            }}
          >
            <Console numero={numero} largeur={CADRE.width}>
              {numero === 5 ? <CommandesTir /> : null}
            </Console>
            <Inserts scene={scene} />
            {numero === 2 ? (
              <VignetteQr
                debut={phrases[0].debut + 3.4}
                fin={phrases[1].debut}
              />
            ) : null}
            <Touches numero={numero} />
            {numero === 8 ? (
              <Sequence
                from={image(feuille)}
                durationInFrames={image(carton - feuille) + 15}
              >
                <Feuille />
              </Sequence>
            ) : null}
          </div>
          {numero === 8 ? (
            <Sequence from={image(carton)}>
              <CartonFinal />
            </Sequence>
          ) : null}
        </>
      )}
      <SousTitres phrases={phrases} />
    </AbsoluteFill>
  );
};

export const Tutoriel: React.FC = () => {
  const { fps } = useVideoConfig();
  let debut = 0;
  return (
    <AbsoluteFill style={{ fontFamily: POLICE }}>
      <Fond />
      {SCENES.map((scene) => {
        const from = debut * fps;
        debut += scene.duree;
        return (
          <Sequence
            key={scene.numero}
            from={from}
            durationInFrames={scene.duree * fps}
            name={`${scene.numero}. ${scene.titre}`}
          >
            <Scene scene={scene} />
            {scene.phrases.map((phrase) => (
              <Sequence
                key={phrase.fichier}
                from={Math.round(phrase.debut * fps)}
              >
                <Audio src={staticFile(phrase.fichier)} />
              </Sequence>
            ))}
          </Sequence>
        );
      })}
    </AbsoluteFill>
  );
};
