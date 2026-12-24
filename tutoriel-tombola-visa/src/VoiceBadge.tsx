import {useWindowedAudioData, visualizeAudio} from "@remotion/media-utils";
import {staticFile, useCurrentFrame, useVideoConfig} from "remotion";

export const VoiceBadge: React.FC<{src: string}> = ({src}) => {
  const frame = useCurrentFrame();
  const {fps, width} = useVideoConfig();
  const {audioData, dataOffsetInSeconds} = useWindowedAudioData({
    src: staticFile(src),
    frame,
    fps,
    windowInSeconds: 8,
  });
  const portrait = width < 1400;
  const bars = audioData
    ? visualizeAudio({
        fps,
        frame,
        audioData,
        numberOfSamples: 32,
        optimizeFor: "speed",
        dataOffsetInSeconds,
      }).slice(0, 8)
    : [0.2, 0.35, 0.5, 0.3, 0.45, 0.25, 0.4, 0.2];

  return (
    <div
      style={{
        position: "absolute",
        top: portrait ? 36 : 28,
        left: portrait ? undefined : 48,
        right: portrait ? 36 : undefined,
        display: "flex",
        alignItems: "center",
        gap: 12,
        padding: "10px 14px",
        borderRadius: 999,
        background: "rgba(8, 20, 38, 0.72)",
        border: "1px solid rgba(52, 211, 153, 0.45)",
        boxShadow: "0 10px 30px rgba(0,0,0,0.28)",
      }}
    >
      <div
        style={{
          width: portrait ? 54 : 48,
          height: portrait ? 54 : 48,
          borderRadius: "50%",
          background: "linear-gradient(160deg, #f0d59a, #c8963e)",
          color: "#102033",
          display: "flex",
          alignItems: "center",
          justifyContent: "center",
          fontWeight: 800,
          fontSize: 18,
        }}
      >
        PF
      </div>
      <div style={{display: "flex", alignItems: "flex-end", gap: 3, height: 28}}>
        {bars.map((value, index) => (
          <div
            key={index}
            style={{
              width: 4,
              height: Math.max(6, Math.round(value * 28)),
              borderRadius: 99,
              background: index % 2 === 0 ? "#34d399" : "#e8c47a",
            }}
          />
        ))}
      </div>
    </div>
  );
};
