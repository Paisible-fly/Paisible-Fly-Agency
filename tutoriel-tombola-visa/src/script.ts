export type SceneId =
  | "intro"
  | "identite"
  | "contact"
  | "document"
  | "validation"
  | "outro";

export type SceneScript = {
  id: SceneId;
  title: string;
  narration: string;
  phrases: string[];
};

export const SCENES: SceneScript[] = [
  {
    id: "intro",
    title: "Introduction",
    narration:
      "Bienvenue. Voici comment remplir le formulaire du Jeu Tombola Visa.",
    phrases: [
      "Bienvenue.",
      "Voici comment remplir le formulaire du Jeu Tombola Visa.",
    ],
  },
  {
    id: "identite",
    title: "Identité complète",
    narration:
      "Commencez par votre identité. Indiquez votre nom, votre post-nom, votre prénom, puis votre date et votre lieu de naissance. Écrivez exactement comme sur votre passeport ou pièce d'identité.",
    phrases: [
      "Commencez par votre identité.",
      "Indiquez votre nom, votre post-nom, votre prénom,",
      "puis votre date et votre lieu de naissance.",
      "Écrivez exactement comme sur votre passeport ou pièce d'identité.",
    ],
  },
  {
    id: "contact",
    title: "Coordonnées et contact",
    narration:
      "Ajoutez votre numéro WhatsApp, votre adresse e-mail et votre ville ou commune. Le numéro doit être joignable, car c'est par là que nous vous contactons en cas de tirage au sort.",
    phrases: [
      "Ajoutez votre numéro WhatsApp, votre adresse e-mail et votre ville ou commune.",
      "Le numéro doit être joignable,",
      "car c'est par là que nous vous contactons en cas de tirage au sort.",
    ],
  },
  {
    id: "document",
    title: "Document d'identité",
    narration:
      "Téléversez ensuite une photo de votre pièce d'identité. L'image doit être nette, lisible, bien cadrée, et dans un format accepté, JPG ou PNG.",
    phrases: [
      "Téléversez ensuite une photo de votre pièce d'identité.",
      "L'image doit être nette, lisible, bien cadrée,",
      "et dans un format accepté, JPG ou PNG.",
    ],
  },
  {
    id: "validation",
    title: "Validation et confirmation",
    narration:
      "Cochez les conditions, puis cliquez sur Participer. Votre reçu apparaît avec votre numéro de ticket. Conservez ce numéro jusqu'au tirage.",
    phrases: [
      "Cochez les conditions, puis cliquez sur Participer.",
      "Votre reçu apparaît avec votre numéro de ticket.",
      "Conservez ce numéro jusqu'au tirage.",
    ],
  },
  {
    id: "outro",
    title: "Les erreurs à éviter",
    narration:
      "Trois erreurs à éviter : un nom différent de la pièce d'identité, un numéro injoignable, et une photo floue. Remplissez le formulaire avec soin, puis soumettez votre participation.",
    phrases: [
      "Trois erreurs à éviter :",
      "un nom différent de la pièce d'identité, un numéro injoignable, et une photo floue.",
      "Remplissez le formulaire avec soin, puis soumettez votre participation.",
    ],
  },
];
