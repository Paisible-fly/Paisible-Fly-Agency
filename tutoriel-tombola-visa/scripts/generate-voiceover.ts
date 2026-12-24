import {spawnSync} from "node:child_process";
import {mkdirSync, readFileSync, writeFileSync, existsSync} from "node:fs";
import path from "node:path";
import {config as loadEnv} from "dotenv";
import type {Caption} from "@remotion/captions";
import {SCENES, type SceneId} from "../src/script";

loadEnv();

const ROOT = path.resolve(__dirname, "..");
const AUDIO_DIR = path.join(ROOT, "public", "audio");
const GENERATED = path.join(ROOT, "src", "generated", "voiceover.json");
const FPS = 30;
const HOLD_FRAMES = 10;

type SceneTiming = {
  id: SceneId;
  title: string;
  audio: string;
  durationSec: number;
  durationInFrames: number;
  captions: Caption[];
};

const voice = process.env.VOICEOVER_VOICE || "fr-FR-DeniseNeural";
const elevenKey = (process.env.ELEVENLABS_API_KEY || "").trim();

const run = (command: string, args: string[]) => {
  const result = spawnSync(command, args, {encoding: "utf8"});
  if (result.status !== 0) {
    throw new Error(
      `${command} ${args.join(" ")}\n${result.stderr || result.stdout || "échec"}`,
    );
  }
  return result.stdout;
};

const probeDuration = (file: string) => {
  const output = run("ffprobe", [
    "-v",
    "error",
    "-show_entries",
    "format=duration",
    "-of",
    "default=noprint_wrappers=1:nokey=1",
    file,
  ]).trim();
  const duration = Number(output);
  if (!Number.isFinite(duration) || duration <= 0) {
    throw new Error(`Durée illisible pour ${file}: ${output}`);
  }
  return duration;
};

const parseTimestamp = (value: string) => {
  const normalized = value.trim().replace(",", ".");
  const parts = normalized.split(":");
  if (parts.length !== 3) {
    throw new Error(`Horodatage VTT invalide: ${value}`);
  }
  const hours = Number(parts[0]);
  const minutes = Number(parts[1]);
  const seconds = Number(parts[2]);
  return ((hours * 60 + minutes) * 60 + seconds) * 1000;
};

const parseVtt = (file: string): Caption[] => {
  const raw = readFileSync(file, "utf8").replace(/^\uFEFF/, "");
  const blocks = raw.split(/\n\s*\n/);
  const captions: Caption[] = [];
  for (const block of blocks) {
    const lines = block
      .split("\n")
      .map((line) => line.trim())
      .filter(Boolean);
    const timing = lines.find((line) => line.includes("-->"));
    if (!timing) {
      continue;
    }
    const [startRaw, endRaw] = timing.split("-->").map((part) => part.trim());
    const text = lines
      .slice(lines.indexOf(timing) + 1)
      .join(" ")
      .replace(/<[^>]+>/g, "")
      .trim();
    if (!text) {
      continue;
    }
    const startMs = parseTimestamp(startRaw);
    const endMs = parseTimestamp(endRaw.split(/\s+/)[0]);
    captions.push({
      text: captions.length === 0 ? text : ` ${text}`,
      startMs,
      endMs,
      timestampMs: Math.round((startMs + endMs) / 2),
      confidence: null,
    });
  }
  return captions;
};

const fallbackCaptions = (
  phrases: string[],
  durationSec: number,
): Caption[] => {
  const weights = phrases.map((phrase) => Math.max(phrase.length, 1));
  const total = weights.reduce((sum, weight) => sum + weight, 0);
  let cursor = 0;
  return phrases.map((phrase, index) => {
    const span = (weights[index] / total) * durationSec * 1000;
    const startMs = cursor;
    const endMs = index === phrases.length - 1 ? durationSec * 1000 : cursor + span;
    cursor = endMs;
    return {
      text: index === 0 ? phrase : ` ${phrase}`,
      startMs,
      endMs,
      timestampMs: Math.round((startMs + endMs) / 2),
      confidence: null,
    };
  });
};

const synthesizeEdge = (text: string, mp3: string, vtt: string) => {
  run("python3", [
    "-m",
    "edge_tts",
    "--voice",
    voice,
    "--rate=-4%",
    "--text",
    text,
    "--write-media",
    mp3,
    "--write-subtitles",
    vtt,
  ]);
};

const synthesizeEleven = async (text: string, mp3: string) => {
  const voiceId = process.env.ELEVENLABS_VOICE_ID || "EXAVITQu4vr4xnSDxMaL";
  const model = process.env.ELEVENLABS_MODEL || "eleven_multilingual_v2";
  const response = await fetch(
    `https://api.elevenlabs.io/v1/text-to-speech/${voiceId}`,
    {
      method: "POST",
      headers: {
        "xi-api-key": elevenKey,
        "Content-Type": "application/json",
        Accept: "audio/mpeg",
      },
      body: JSON.stringify({
        text,
        model_id: model,
      }),
    },
  );
  if (!response.ok) {
    const detail = await response.text();
    throw new Error(`ElevenLabs a refusé la synthèse (${response.status}): ${detail}`);
  }
  const buffer = Buffer.from(await response.arrayBuffer());
  writeFileSync(mp3, buffer);
};

const main = async () => {
  mkdirSync(AUDIO_DIR, {recursive: true});
  mkdirSync(path.dirname(GENERATED), {recursive: true});
  const provider = elevenKey ? "elevenlabs" : "edge-tts";
  const scenes: SceneTiming[] = [];

  for (const [index, scene] of SCENES.entries()) {
    const stem = `scene-${index + 1}-${scene.id}`;
    const mp3 = path.join(AUDIO_DIR, `${stem}.mp3`);
    const vtt = path.join(AUDIO_DIR, `${stem}.vtt`);
    process.stdout.write(`Voix ${index + 1}/6 — ${scene.title}\n`);

    if (provider === "elevenlabs") {
      await synthesizeEleven(scene.narration, mp3);
    } else {
      synthesizeEdge(scene.narration, mp3, vtt);
    }

    const durationSec = probeDuration(mp3);
    const spokenCaptions = existsSync(vtt) ? parseVtt(vtt) : [];
    const captions =
      spokenCaptions.length > 0
        ? spokenCaptions
        : fallbackCaptions(scene.phrases, durationSec);

    scenes.push({
      id: scene.id,
      title: scene.title,
      audio: `audio/${stem}.mp3`,
      durationSec,
      durationInFrames: Math.ceil(durationSec * FPS) + HOLD_FRAMES,
      captions,
    });
    process.stdout.write(
      `  ${durationSec.toFixed(2)} s, ${scenes[scenes.length - 1].durationInFrames} images\n`,
    );
  }

  const payload = {
    fps: FPS,
    voice: provider === "elevenlabs" ? process.env.ELEVENLABS_VOICE_ID || "elevenlabs" : voice,
    provider,
    scenes,
  };
  writeFileSync(GENERATED, `${JSON.stringify(payload, null, 2)}\n`);
  writeFileSync(
    path.join(AUDIO_DIR, "timings.json"),
    `${JSON.stringify(payload, null, 2)}\n`,
  );
  const total = scenes.reduce((sum, scene) => sum + scene.durationInFrames, 0);
  process.stdout.write(
    `Terminé avec ${provider}. Durée totale : ${(total / FPS).toFixed(1)} s.\n`,
  );
};

main().catch((error: unknown) => {
  const message = error instanceof Error ? error.message : String(error);
  process.stderr.write(`${message}\n`);
  process.exit(1);
});
