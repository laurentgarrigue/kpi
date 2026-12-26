import { Composition } from "remotion";
import { DUREE_TOTALE, Tutoriel } from "./Tutoriel";

const IMAGES_PAR_SECONDE = 30;

export const RemotionRoot: React.FC = () => (
  <Composition
    id="TutorielScoring"
    component={Tutoriel}
    durationInFrames={DUREE_TOTALE * IMAGES_PAR_SECONDE}
    fps={IMAGES_PAR_SECONDE}
    width={1920}
    height={1080}
  />
);
