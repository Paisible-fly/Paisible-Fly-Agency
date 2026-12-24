import "./index.css";
import {Composition, type CalculateMetadataFunction} from "remotion";
import {Tutorial} from "./Tutorial";
import {totalDurationInFrames} from "./voiceover";

const calculateMetadata: CalculateMetadataFunction<Record<string, unknown>> = () => {
  return {
    durationInFrames: totalDurationInFrames(),
    defaultOutName: "tutoriel-tombola-visa",
  };
};

export const RemotionRoot: React.FC = () => {
  return (
    <>
      <Composition
        id="TutorielTombolaVisa"
        component={Tutorial}
        durationInFrames={180}
        fps={30}
        width={1920}
        height={1080}
        calculateMetadata={calculateMetadata}
      />
      <Composition
        id="TutorielTombolaVisaVertical"
        component={Tutorial}
        durationInFrames={180}
        fps={30}
        width={1080}
        height={1920}
        calculateMetadata={calculateMetadata}
      />
    </>
  );
};
