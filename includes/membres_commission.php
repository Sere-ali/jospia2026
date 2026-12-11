<?php
/**
 * Création d'un membre de commission : fiche dans membres_commission + compte de connexion.
 * Utilisée par le formulaire d'inscription et par la page du responsable (ajout de membre).
 */
function membreCommissionCreer(PDO $pdo, $nom, $commission, $contact, $nomPhoto) {
    $matricule = genererMatricule('CM');
    $stmt = $pdo->prepare("INSERT INTO membres_commission (nom_prenoms, commission, contact, photo, matricule) VALUES (?,?,?,?,?)");
    $stmt->execute([$nom, $commission, $contact, $nomPhoto, $matricule]);
    $membreId = (int)$pdo->lastInsertId();

    [$identifiant, $motDePasse] = genererIdentifiantMotDePasse($contact);
    $chk = $pdo->prepare("SELECT COUNT(*) FROM comptes WHERE identifiant = ?");
    $chk->execute([$identifiant]);
    if ($chk->fetchColumn() > 0) $identifiant .= '_' . $membreId;

    $hash = password_hash($motDePasse, PASSWORD_DEFAULT);
    $pdo->prepare("INSERT INTO comptes (identifiant, mot_de_passe, mdp_initial, role, membre_id, nom_affiche) VALUES (?,?,?,?,?,?)")
        ->execute([$identifiant, $hash, $motDePasse, 'membre', $membreId, $nom]);

    return ['membre_id' => $membreId, 'matricule' => $matricule, 'id' => $identifiant, 'mdp' => $motDePasse];
}
