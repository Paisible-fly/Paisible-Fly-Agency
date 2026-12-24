import type {Caption} from "@remotion/captions";
import raw from "./generated/voiceover.json";
import type {SceneId} from "./script";

export type SceneTiming = {
  id: SceneId;
  title: string;
  audio: string;
  durationSec: number;
  durationInFrames: number;
  captions: Caption[];
};

export type VoiceoverData = {
  fps: number;
  voice: string;
  provider: string;
  scenes: SceneTiming[];
};

export const voiceover = raw as VoiceoverData;

export const totalDurationInFrames = () => {
  if (voiceover.scenes.length === 0) {
    return 180;
  }
  return voiceover.scenes.reduce((sum, scene) => sum + scene.durationInFrames, 0);
};
