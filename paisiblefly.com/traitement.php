<?php
// 1. Connexion à la base de données
$host = "localhost";
$dbname = "u764834466_paisible_db";
$user = "u764834466_Paisiblify_ad"; // Utilisateur visible sur votre image précédente
$pass = "";

try {
    $db = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $pass);
} catch (Exception $e) {
    die("Erreur de connexion : " . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nom = htmlspecialchars($_POST['nom_voyageur']);
    $email = htmlspecialchars($_POST['email']);
    $tel = htmlspecialchars($_POST['telephone']);
    $fichier = $_FILES['document_pdf'];

    // 2. Gestion du fichier
    $dossier = "uploads/";
    if (!is_dir($dossier)) mkdir($dossier, 0777, true);

    $extension = strtolower(pathinfo($fichier['name'], PATHINFO_EXTENSION));
    $nouveau_nom = "doc_" . time() . "_" . bin2hex(random_bytes(4)) . "." . $extension;
    $chemin_final = $dossier . $nouveau_nom;

    if (move_uploaded_file($fichier['tmp_name'], $chemin_final)) {
        // 3. Enregistrement dans la base de données
        $sql = "INSERT INTO formulaires_voyage (nom_voyageur, email, telephone, nom_fichier_pdf) VALUES (?, ?, ?, ?)";
        $req = $db->prepare($sql);
        $req->execute([$nom, $email, $tel, $nouveau_nom]);

        echo "<h2>Succès !</h2> Votre document a bien été enregistré pour l'agence Paisible Fly.";
    } else {
        echo "Erreur lors de l'envoi du fichier.";
    }
}
?>
