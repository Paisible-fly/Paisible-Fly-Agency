import {Audio} from "@remotion/media";
import {TransitionSeries} from "@remotion/transitions";
import {
  AbsoluteFill,
  CanvasImage,
  Easing,
  Interactive,
  interpolate,
  staticFile,
  useCurrentFrame,
  useVideoConfig,
} from "remotion";
import {loadFont} from "@remotion/google-fonts/Outfit";
import {CaptionsBar} from "./CaptionsBar";
import {VoiceBadge} from "./VoiceBadge";
import type {SceneId} from "./script";
import {voiceover, type SceneTiming} from "./voiceover";

const {fontFamily} = loadFont("normal", {
  weights: ["400", "600", "700", "800"],
  subsets: ["latin"],
});

const VALUES = {
  nom: "KABONGO",
  postnom: "ILUNGA",
  prenom: "GRÂCE",
  naissance: "04/12/1998",
  lieu: "Kinshasa",
  tel: "996372328",
  email: "grace.kabongo@email.com",
  ville: "Gombe",
};

const typed = (value: string, frame: number, start: number, end: number) => {
  const count = Math.round(
    interpolate(frame, [start, end], [0, value.length], {
      extrapolateLeft: "clamp",
      extrapolateRight: "clamp",
    }),
  );
  return value.slice(0, count);
};

const Field: React.FC<{
  label: string;
  value: string;
  active: boolean;
  wide?: boolean;
}> = ({label, value, active, wide}) => {
  return (
    <div style={{gridColumn: wide ? "1 / -1" : undefined}}>
      <div
        style={{
          color: "#d6deea",
          fontSize: 18,
          fontWeight: 700,
          marginBottom: 6,
          letterSpacing: 0.2,
        }}
      >
        {label}
      </div>
      <div
        style={{
          minHeight: 46,
          borderRadius: 14,
          padding: "10px 14px",
          background: active ? "rgba(16, 185, 129, 0.12)" : "rgba(255,255,255,0.06)",
          border: active
            ? "1.5px solid rgba(232, 196, 122, 0.95)"
            : "1.5px solid rgba(255,255,255,0.12)",
          color: "#f8fafc",
          fontSize: 24,
          fontWeight: 700,
          display: "flex",
          alignItems: "center",
        }}
      >
        {value}
        {active ? (
          <span
            style={{
              width: 2,
              height: 26,
              marginLeft: 3,
              background: "#e8c47a",
            }}
          />
        ) : null}
      </div>
    </div>
  );
};

const Cursor: React.FC<{x: number; y: number; click: number}> = ({
  x,
  y,
  click,
}) => {
  return (
    <div
      style={{
        position: "absolute",
        left: x,
        top: y,
        width: 28,
        height: 28,
        translate: "-4px -2px",
        scale: 1 - click * 0.18,
        zIndex: 5,
      }}
    >
      <svg width="28" height="28" viewBox="0 0 28 28">
        <path
          d="M4 3 L4 23 L10 17 L14 25 L18 23 L14 15 L22 15 Z"
          fill="#fff"
          stroke="#0f172a"
          strokeWidth="1.4"
        />
      </svg>
    </div>
  );
};

const FormCard: React.FC<{scene: SceneId; frame: number; duration: number}> = ({
  scene,
  frame,
  duration,
}) => {
  const {width, height} = useVideoConfig();
  const portrait = height > width;
  const nomEnd = Math.round(duration * 0.28);
  const postEnd = Math.round(duration * 0.46);
  const prenomEnd = Math.round(duration * 0.62);
  const dateEnd = Math.round(duration * 0.78);
  const lieuEnd = Math.round(duration * 0.94);

  const telEnd = Math.round(duration * 0.34);
  const mailEnd = Math.round(duration * 0.62);
  const villeEnd = Math.round(duration * 0.9);

  const showIdentity = scene !== "intro";
  const identityDone = scene !== "intro" && scene !== "identite";
  const contactDone =
    scene === "document" || scene === "validation" || scene === "outro";
  const uploaded = scene === "validation" || scene === "outro" || (scene === "document" && frame > duration * 0.45);
  const checked = scene === "outro" || (scene === "validation" && frame > duration * 0.16);
  const submitted = scene === "outro" || (scene === "validation" && frame > duration * 0.38);

  const nom = identityDone
    ? VALUES.nom
    : scene === "identite"
      ? typed(VALUES.nom, frame, Math.round(duration * 0.08), nomEnd)
      : "";
  const postnom = identityDone
    ? VALUES.postnom
    : scene === "identite"
      ? typed(VALUES.postnom, frame, nomEnd, postEnd)
      : "";
  const prenom = identityDone
    ? VALUES.prenom
    : scene === "identite"
      ? typed(VALUES.prenom, frame, postEnd, prenomEnd)
      : "";
  const naissance = identityDone
    ? VALUES.naissance
    : scene === "identite"
      ? typed(VALUES.naissance, frame, prenomEnd, dateEnd)
      : "";
  const lieu = identityDone
    ? VALUES.lieu
    : scene === "identite"
      ? typed(VALUES.lieu, frame, dateEnd, lieuEnd)
      : "";
  const tel = contactDone
    ? VALUES.tel
    : scene === "contact"
      ? typed(VALUES.tel, frame, Math.round(duration * 0.08), telEnd)
      : "";
  const email = contactDone
    ? VALUES.email
    : scene === "contact"
      ? typed(VALUES.email, frame, telEnd, mailEnd)
      : "";
  const ville = contactDone
    ? VALUES.ville
    : scene === "contact"
      ? typed(VALUES.ville, frame, mailEnd, villeEnd)
      : "";

  const zoom =
    scene === "identite" || scene === "contact" || scene === "document"
      ? 1.04
      : 1;

  return (
    <div
      style={{
        width: "100%",
        borderRadius: 28,
        padding: 28,
        background: "rgba(10, 22, 40, 0.72)",
        border: "1px solid rgba(255,255,255,0.14)",
        boxShadow: "0 30px 80px rgba(0,0,0,0.35)",
        backdropFilter: "blur(18px)",
        scale: portrait ? zoom : zoom * 0.9,
        transformOrigin: "top center",
        position: "relative",
      }}
    >
      <div style={{display: "flex", justifyContent: "space-between", marginBottom: 18}}>
        <div>
          <div style={{color: "#e8c47a", fontWeight: 800, letterSpacing: 1.4, fontSize: 16}}>
            PAISIBLE FLY
          </div>
          <div style={{color: "white", fontSize: 34, fontWeight: 800}}>
            Jeu Tombola Visa
          </div>
        </div>
        <div
          style={{
            alignSelf: "center",
            color: "#052e1c",
            background: "#34d399",
            borderRadius: 999,
            padding: "8px 14px",
            fontWeight: 800,
            fontSize: 16,
          }}
        >
          Participation
        </div>
      </div>

      {submitted ? (
        <div
          style={{
            borderRadius: 22,
            padding: 22,
            background: "linear-gradient(180deg, rgba(16,185,129,0.18), rgba(8,20,38,0.4))",
            border: "1px solid rgba(52,211,153,0.5)",
            textAlign: "center",
          }}
        >
          <div style={{color: "#34d399", fontSize: 22, fontWeight: 800}}>Participation enregistrée</div>
          <div style={{color: "white", fontSize: 28, marginTop: 10}}>Votre numéro de ticket</div>
          <div style={{color: "#e8c47a", fontSize: 64, fontWeight: 800, marginTop: 8}}>TV-482-917</div>
          <div style={{color: "#d6deea", fontSize: 20, marginTop: 8}}>
            Conservez ce reçu jusqu'au tirage au sort.
          </div>
        </div>
      ) : (
        <>
          <div
            style={{
              display: "grid",
              gridTemplateColumns: portrait ? "1fr" : "1fr 1fr 1fr",
              gap: 12,
              opacity: showIdentity || scene === "intro" ? 1 : 0.45,
            }}
          >
            <Field label="Nom" value={nom} active={scene === "identite" && frame < nomEnd} />
            <Field label="Post-nom" value={postnom} active={scene === "identite" && frame >= nomEnd && frame < postEnd} />
            <Field label="Prénom" value={prenom} active={scene === "identite" && frame >= postEnd && frame < prenomEnd} />
            <Field label="Date de naissance" value={naissance} active={scene === "identite" && frame >= prenomEnd && frame < dateEnd} />
            <Field label="Lieu de naissance" value={lieu} active={scene === "identite" && frame >= dateEnd} wide />
          </div>

          <div style={{display: "grid", gridTemplateColumns: portrait ? "1fr" : "1fr 1fr", gap: 12, marginTop: 12}}>
            <Field label="Téléphone WhatsApp" value={tel ? `+243 ${tel}` : ""} active={scene === "contact" && frame < telEnd} />
            <Field label="Ville / Commune" value={ville} active={scene === "contact" && frame >= mailEnd} />
            <Field label="Adresse e-mail" value={email} active={scene === "contact" && frame >= telEnd && frame < mailEnd} wide />
          </div>

          <div
            style={{
              marginTop: 14,
              borderRadius: 16,
              padding: 14,
              border: scene === "document" ? "1.5px solid #e8c47a" : "1.5px dashed rgba(255,255,255,0.25)",
              display: "flex",
              gap: 16,
              alignItems: "center",
              minHeight: 92,
            }}
          >
            {uploaded ? (
              <CanvasImage
                src={staticFile("piece-identite.svg")}
                style={{width: 148, height: 92, borderRadius: 10, objectFit: "cover"}}
              />
            ) : (
              <div
                style={{
                  width: 148,
                  height: 92,
                  borderRadius: 10,
                  background: "rgba(255,255,255,0.06)",
                  color: "#d6deea",
                  display: "flex",
                  alignItems: "center",
                  justifyContent: "center",
                  fontWeight: 700,
                }}
              >
                Photo
              </div>
            )}
            <div>
              <div style={{color: "white", fontWeight: 800, fontSize: 22}}>
                Pièce d'identité
              </div>
              <div style={{color: "#d6deea", fontSize: 18, marginTop: 4}}>
                {uploaded
                  ? "Image nette, lisible, format JPG accepté."
                  : "JPG ou PNG, photo nette et lisible."}
              </div>
            </div>
          </div>

          <div style={{display: "flex", alignItems: "center", gap: 12, marginTop: 16}}>
            <div
              style={{
                width: 28,
                height: 28,
                borderRadius: 8,
                border: "2px solid #e8c47a",
                background: checked ? "#34d399" : "transparent",
                color: "#052e1c",
                display: "flex",
                alignItems: "center",
                justifyContent: "center",
                fontWeight: 900,
              }}
            >
              {checked ? "✓" : ""}
            </div>
            <div style={{color: "#f8fafc", fontSize: 20, fontWeight: 650}}>
              J'accepte les conditions du Jeu Tombola Visa
            </div>
          </div>

          <div
            style={{
              marginTop: 16,
              height: 58,
              borderRadius: 16,
              background: "linear-gradient(90deg, #c8963e, #e8c47a)",
              color: "#1a1408",
              display: "flex",
              alignItems: "center",
              justifyContent: "center",
              fontSize: 24,
              fontWeight: 800,
              scale: scene === "validation" && frame > duration * 0.3 && frame < duration * 0.38 ? 0.97 : 1,
            }}
          >
            Participer / Soumettre
          </div>
        </>
      )}
    </div>
  );
};

const cursorFor = (scene: SceneId, frame: number, duration: number) => {
  const p = frame / Math.max(duration, 1);
  if (scene === "identite") {
    const points = [
      {at: 0.02, x: 150, y: 168},
      {at: 0.28, x: 430, y: 168},
      {at: 0.46, x: 700, y: 168},
      {at: 0.62, x: 180, y: 268},
      {at: 0.78, x: 220, y: 348},
    ];
    return pointAlong(points, p);
  }
  if (scene === "contact") {
    return pointAlong(
      [
        {at: 0.04, x: 210, y: 400},
        {at: 0.34, x: 240, y: 490},
        {at: 0.62, x: 640, y: 400},
      ],
      p,
    );
  }
  if (scene === "document") {
    return pointAlong(
      [
        {at: 0.05, x: 180, y: 690},
        {at: 0.4, x: 240, y: 710},
      ],
      p,
    );
  }
  if (scene === "validation") {
    return pointAlong(
      [
        {at: 0.06, x: 48, y: 700},
        {at: 0.28, x: 460, y: 780},
      ],
      p,
    );
  }
  return {x: 860, y: 640};
};

const pointAlong = (
  points: {at: number; x: number; y: number}[],
  p: number,
) => {
  if (p <= points[0].at) {
    return points[0];
  }
  for (let i = 1; i < points.length; i++) {
    if (p <= points[i].at) {
      const prev = points[i - 1];
      const next = points[i];
      const local = (p - prev.at) / (next.at - prev.at);
      return {
        x: prev.x + (next.x - prev.x) * local,
        y: prev.y + (next.y - prev.y) * local,
      };
    }
  }
  return points[points.length - 1];
};

const SceneBody: React.FC<{scene: SceneTiming}> = ({scene}) => {
  const frame = useCurrentFrame();
  const {width, height, durationInFrames} = useVideoConfig();
  const portrait = height > width;
  const cursor = cursorFor(scene.id, frame, durationInFrames);
  const click = interpolate(
    frame,
    [8, 14, 20],
    [0, 1, 0],
    {extrapolateLeft: "clamp", extrapolateRight: "clamp"},
  );

  return (
    <AbsoluteFill
      style={{
        fontFamily,
        background:
          "radial-gradient(circle at 20% 10%, rgba(232,196,122,0.22), transparent 32%), radial-gradient(circle at 90% 80%, rgba(16,185,129,0.2), transparent 30%), #07111f",
        color: "white",
      }}
    >
      <AbsoluteFill
        style={{
          padding: portrait ? "120px 48px 220px" : "48px 80px 210px",
          display: "flex",
          flexDirection: portrait ? "column" : "row",
          gap: 36,
          alignItems: "center",
        }}
      >
        <div style={{width: portrait ? "100%" : 520, flexShrink: 0}}>
          <Interactive.Div
            name="Scene kicker"
            style={{
              color: "#e8c47a",
              fontSize: portrait ? 28 : 24,
              fontWeight: 800,
              letterSpacing: 1.6,
              opacity: interpolate(frame, [0, 12], [0, 1], {
                extrapolateLeft: "clamp",
                extrapolateRight: "clamp",
              }),
            }}
          >
            TUTORIEL
          </Interactive.Div>
          <Interactive.Div
            name="Scene title"
            style={{
              marginTop: 12,
              fontSize: portrait ? 64 : 68,
              lineHeight: 1.05,
              fontWeight: 800,
              opacity: interpolate(frame, [4, 18], [0, 1], {
                extrapolateLeft: "clamp",
                extrapolateRight: "clamp",
                easing: Easing.bezier(0.16, 1, 0.3, 1),
              }),
              translate: interpolate(frame, [4, 18], ["0px 18px", "0px 0px"], {
                extrapolateLeft: "clamp",
                extrapolateRight: "clamp",
              }),
            }}
          >
            {scene.id === "intro"
              ? "Comment remplir le formulaire du Jeu Tombola Visa"
              : scene.title}
          </Interactive.Div>
          <div
            style={{
              marginTop: 18,
              color: "#d6deea",
              fontSize: portrait ? 28 : 26,
              lineHeight: 1.35,
              fontWeight: 600,
            }}
          >
            {scene.id === "intro"
              ? "Un guide clair pour envoyer une participation complète, lisible et joignable."
              : scene.id === "outro"
                ? "Nom identique à la pièce, numéro joignable, photo nette."
                : "Suivez le curseur : chaque champ se remplit sous vos yeux."}
          </div>
          {scene.id === "outro" ? (
            <div style={{marginTop: 28, display: "flex", flexDirection: "column", gap: 12}}>
              {[
                "Nom différent de la pièce d'identité",
                "Numéro WhatsApp injoignable",
                "Photo floue ou illisible",
              ].map((item) => (
                <div
                  key={item}
                  style={{
                    padding: "14px 16px",
                    borderRadius: 16,
                    background: "rgba(255,255,255,0.06)",
                    border: "1px solid rgba(232,196,122,0.35)",
                    fontSize: 24,
                    fontWeight: 700,
                  }}
                >
                  {item}
                </div>
              ))}
              <div
                style={{
                  marginTop: 8,
                  color: "#34d399",
                  fontSize: 28,
                  fontWeight: 800,
                }}
              >
                Remplissez le formulaire, puis soumettez votre participation.
              </div>
            </div>
          ) : null}
        </div>
        <div style={{flex: 1, width: "100%", position: "relative", alignSelf: "flex-start"}}>
          <FormCard scene={scene.id} frame={frame} duration={durationInFrames} />
          {scene.id !== "intro" && scene.id !== "outro" ? (
            <Cursor x={cursor.x} y={cursor.y} click={click} />
          ) : null}
        </div>
      </AbsoluteFill>
      <VoiceBadge src={scene.audio} />
      <CaptionsBar captions={scene.captions} />
      <Audio name={`Voix ${scene.title}`} src={staticFile(scene.audio)} />
    </AbsoluteFill>
  );
};

export const Tutorial: React.FC = () => {
  if (voiceover.scenes.length === 0) {
    return (
      <AbsoluteFill
        style={{
          background: "#07111f",
          color: "white",
          justifyContent: "center",
          alignItems: "center",
          fontFamily,
          fontSize: 42,
        }}
      >
        Lancez npm run audio pour générer la voix off.
      </AbsoluteFill>
    );
  }

  return (
    <TransitionSeries>
      {voiceover.scenes.map((scene) => (
        <TransitionSeries.Sequence
          key={scene.id}
          name={scene.title}
          durationInFrames={scene.durationInFrames}
        >
          <SceneBody scene={scene} />
        </TransitionSeries.Sequence>
      ))}
    </TransitionSeries>
  );
};
