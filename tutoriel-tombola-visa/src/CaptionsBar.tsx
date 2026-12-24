import type {Caption} from "@remotion/captions";
import {AbsoluteFill, useCurrentFrame, useVideoConfig} from "remotion";

export const CaptionsBar: React.FC<{captions: Caption[]}> = ({captions}) => {
  const frame = useCurrentFrame();
  const {fps, width} = useVideoConfig();
  const now = (frame / fps) * 1000;
  const active = captions.find(
    (caption) => now >= caption.startMs && now < caption.endMs,
  );
  if (!active) {
    return null;
  }
  const portrait = width < 1400;
  return (
    <AbsoluteFill
      style={{
        justifyContent: "flex-end",
        alignItems: "center",
        paddingBottom: portrait ? 56 : 36,
        pointerEvents: "none",
      }}
    >
      <div
        style={{
          maxWidth: portrait ? width - 96 : 1280,
          padding: portrait ? "18px 28px" : "16px 32px",
          borderRadius: 22,
          background: "rgba(6, 16, 32, 0.78)",
          border: "1px solid rgba(232, 196, 122, 0.45)",
          boxShadow: "0 16px 40px rgba(0,0,0,0.35)",
          color: "#f8fafc",
          fontSize: portrait ? 36 : 34,
          lineHeight: 1.25,
          fontWeight: 700,
          textAlign: "center",
        }}
      >
        {active.text.trim()}
      </div>
    </AbsoluteFill>
  );
};
