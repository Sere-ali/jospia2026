<?php
$titrePage = "Inscription Séminariste";
require_once __DIR__ . '/includes/header.php';

if (parametre('inscriptions_seminaristes', '1') === '0') {
    echo '<div class="container" style="max-width:640px;margin:40px auto;"><div class="carte" style="text-align:center;"><h2>Inscriptions fermées</h2><p>Les inscriptions des séminaristes sont closes pour le moment.</p><a href="' . BASE_URL . '/" class="btn btn-outline">&larr; Accueil</a></div></div>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$erreurs = [];
$succes = null;
$identifiantsGeneres = null;
$sections = sectionsParAnyama();
anyamaPreparer($pdo);
ticketsInscriptionPreparer($pdo);

// Étape 1 : numéro de ticket. Sans ticket valide (généré par la commission Finance et non utilisé), pas d'inscription.
$ticketValide = $_SESSION['ticket_inscription'] ?? null;
if ($ticketValide) { [, $errT] = ticketVerifierPourInscription($pdo, $ticketValide); if ($errT) { $ticketValide = null; unset($_SESSION['ticket_inscription']); } }
$erreurTicket = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['etape'] ?? '') === 'ticket') {
    $essais = $_SESSION['ticket_essais'] ?? ['n' => 0, 't' => time()];
    if (time() - $essais['t'] > 900) { $essais = ['n' => 0, 't' => time()]; }
    if ($essais['n'] >= 10) {
        $erreurTicket = "Trop d'essais de numéro de ticket. Réessayez dans 15 minutes ou rapprochez-vous de la commission Finance.";
    } else {
        [$codeT, $erreurTicket] = ticketVerifierPourInscription($pdo, $_POST['ticket'] ?? '');
        if ($erreurTicket) { $essais['n']++; } else { $_SESSION['ticket_inscription'] = $ticketValide = $codeT; $essais = ['n' => 0, 't' => time()]; }
    }
    $_SESSION['ticket_essais'] = $essais;
    if (!$erreurTicket) { redirect('/inscription_seminariste'); }
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['changer_ticket'])) { unset($_SESSION['ticket_inscription']); redirect('/inscription_seminariste'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['etape'] ?? '') !== 'ticket') {
    $nom = trim($_POST['nom_prenoms'] ?? '');
    $genre = $_POST['genre'] ?? '';
    $niveauEtude = mb_strtoupper(trim($_POST['niveau_etude'] ?? ''), 'UTF-8');
    $anyama = $_POST['anyama'] ?? '';
    $section = $_POST['section'] ?? '';
    $sectionAutre = trim($_POST['section_autre'] ?? '');
    $lieuResidence = trim($_POST['lieu_residence'] ?? '');
    $maladie = $_POST['maladie'] ?? 'Aucune';
    $maladieAutre = trim($_POST['maladie_autre'] ?? '');
    $age = (int)($_POST['age'] ?? 0);
    $contact = numeroLocal($_POST['contact'] ?? '');
    $parentNom = trim($_POST['parent_nom'] ?? '');
    $parentLien = trim($_POST['parent_lien'] ?? '');
    $parentContact = numeroLocal($_POST['parent_contact'] ?? '');

    if ($nom === '') $erreurs[] = "Le nom et prénoms sont obligatoires.";
    if (!in_array($genre, ['Masculin', 'Féminin'], true)) $erreurs[] = "Veuillez préciser le genre.";
    if ($niveauEtude === '') $erreurs[] = "Le niveau d'études est obligatoire.";
    $exterieur = ($anyama === ANYAMA_EXTERIEUR);
    if (!isset($sections[$anyama])) $erreurs[] = "Veuillez choisir Anyama 1, Anyama 2 ou Autre (extérieur).";
    elseif (!$exterieur && !in_array($section, $sections[$anyama], true)) $erreurs[] = "Veuillez choisir une section valide.";
    if (!$exterieur && $section === 'Autre' && $sectionAutre === '') $erreurs[] = "Veuillez préciser le nom de la section.";
    if ($lieuResidence === '') $erreurs[] = "Le lieu de résidence est obligatoire.";
    if ($age < 5 || $age > 100) $erreurs[] = "Veuillez indiquer un âge valide.";
    if ($contact === '' || !preg_match('/^[0-9]{10}$/', $contact)) $erreurs[] = "Le contact doit contenir uniquement des chiffres (10 chiffres).";
    if ($maladie === 'Autre' && $maladieAutre === '') $erreurs[] = "Veuillez préciser la maladie.";
    if ($parentNom === '') $erreurs[] = "Le nom du parent/tuteur (contact d'urgence) est obligatoire.";
    if ($parentContact === '' || !preg_match('/^[0-9]{10}$/', $parentContact)) $erreurs[] = "Le contact du parent/tuteur doit contenir uniquement des chiffres (10 chiffres).";
    if (empty($_FILES['photo']['name'])) $erreurs[] = "La photo est obligatoire.";
    if (!$ticketValide) $erreurs[] = "Saisissez d'abord un numéro de ticket valide.";

    // PAIEMENT : en espèces, auprès de la commission Finance (aucun paiement en ligne).
    $referenceTx = '';

    if (empty($erreurs)) {
        $nomPhoto = uploadPhoto($_FILES['photo']);
        if (!$nomPhoto) $erreurs[] = "La photo n'a pas pu être enregistrée (formats acceptés : jpg, jpeg, png, webp - 5 Mo max).";
    }

    if (empty($erreurs)) {
        $sectionFinale = $exterieur ? ($sectionAutre !== '' ? $sectionAutre : 'Extérieur') : (($section === 'Autre') ? $sectionAutre : $section);
        $donnees = ['nom' => $nom, 'genre' => $genre, 'niveauEtude' => $niveauEtude, 'anyama' => $anyama, 'section' => $sectionFinale,
            'lieuResidence' => $lieuResidence, 'maladie' => $maladie, 'maladieAutre' => $maladieAutre, 'age' => $age, 'contact' => $contact,
            'parentNom' => $parentNom, 'parentLien' => $parentLien, 'parentContact' => $parentContact];

        // Le dossier est créé ; le ticket acheté vaut paiement, il est validé automatiquement.
        $r = creerInscriptionSeminariste($pdo, $donnees, $nomPhoto, $referenceTx, null, 0);
        // Le ticket a été acheté : le paiement est validé automatiquement (plus de validation par la commission Finance).
        validerPaiement($pdo, (int)$r['paiement_id'], null);
        try {
            $pdo->prepare("UPDATE seminaristes SET ticket_code = ? WHERE id = ?")->execute([$ticketValide, $r['id']]);
        } catch (PDOException $ex) {
            // ticket pris entre-temps par une autre inscription : on annule ce dossier
            $pdo->prepare("DELETE FROM comptes WHERE seminariste_id = ?")->execute([$r['id']]);
            $pdo->prepare("DELETE FROM seminaristes WHERE id = ?")->execute([$r['id']]);
            unset($_SESSION['ticket_inscription']);
            $_SESSION['flash_erreur'] = "Ce ticket vient d'être utilisé pour une autre inscription. Un ticket = un participant.";
            redirect('/inscription_seminariste');
        }
        unset($_SESSION['ticket_inscription']);
        $stC = $pdo->prepare("SELECT * FROM comptes WHERE seminariste_id = ? AND role = 'seminariste' LIMIT 1");
        $stC->execute([$r['id']]);
        $nouveauCompte = false;
        if (!estConnecte() && ($compteNew = $stC->fetch())) {
            $nouveauCompte = true;
            session_regenerate_id(true);
            $_SESSION['compte_id'] = $compteNew['id'];
            $_SESSION['compte'] = $compteNew;
        }
        // Inscription validée automatiquement : le séminariste arrive directement sur sa page.
        if ($nouveauCompte || estConnecte()) { redirect('/espace/fiche?inscrit=1'); }

        $succes = "Inscription reçue. Votre dortoir a été attribué automatiquement : " . $r['dortoir'] . ".";
        $identifiantsGeneres = ['id' => $r['identifiant'], 'mdp' => $r['mdp'], 'matricule' => $r['matricule'], 'dortoir' => $r['dortoir'], 'anyama' => $anyama, 'section' => $sectionFinale];
    }
}
?>
<section class="section form-page">
    <div class="container <?= $succes ? 'form-wrap' : 'form-layout' ?>">
        <?php if (!$succes): $asideType = 'seminariste'; require __DIR__ . '/includes/form_aside.php'; endif; ?>
        <div class="<?= $succes ? '' : 'form-main' ?>">
        <div class="section-titre form-titre">
            <span class="eyebrow">Séminariste</span>
            <h2>Inscription - Séminariste</h2>
            <p class="form-intro">Les champs marqués <span class="req">*</span> sont obligatoires.</p>
        </div>

        <?php if ($succes): ?>
            <div class="alert alert-succes">Inscription enregistrée et validée !</div>
            <div class="carte" style="margin-bottom:24px;">
                <h3>Votre inscription</h3>
                <p class="mono"><strong>Matricule :</strong> <?= e($identifiantsGeneres['matricule']) ?><br>
                   <strong>Sous-comité :</strong> <?= e($identifiantsGeneres['anyama']) ?><br>
                   <strong>Section :</strong> <?= e($identifiantsGeneres['section']) ?></p>
                <p>Votre inscription est <strong>validée automatiquement</strong> : vos <strong>identifiants de connexion</strong> et votre <strong>reçu</strong> sont disponibles. Notez votre matricule <strong><?= e($identifiantsGeneres['matricule']) ?></strong> : il vous permettra de les récupérer sur la page <a href="<?= BASE_URL ?>/statut">« Suivre mon paiement »</a>.</p>
            </div>
            <?php if (estConnecte()): require __DIR__ . '/includes/paiement_bloc.php'; else: ?>
                <a href="<?= BASE_URL ?>/login" class="btn btn-primaire">Me connecter et payer</a>
            <?php endif; ?>
        <?php else: ?>

            <?php if (!$ticketValide): ?>
                <div style="margin:0 0 18px;padding:14px 16px;border-radius:12px;background:#fff4ec;border:1.5px solid #FD7521;color:#14301F;line-height:1.5;">
                    <strong>🎟️ Pas encore de ticket ?</strong><br>
                    Pour l'achat des tickets, veuillez contacter ces numéros :<br>
                    <a href="tel:+2250546155398" style="font-weight:800;font-size:1.15rem;color:#c2540f;text-decoration:none;">05 46 15 53 98</a>
                    &nbsp;/&nbsp;
                    <a href="tel:+2250767752772" style="font-weight:800;font-size:1.15rem;color:#c2540f;text-decoration:none;">07 67 75 27 72</a>
                </div>
            <?php endif; ?>
            <?php foreach ($erreurs as $err): ?>
                <div class="alert alert-erreur"><?= e($err) ?></div>
            <?php endforeach; ?>

            <?php if (!empty($_SESSION['flash_erreur'])): ?><div class="alert alert-erreur"><?= e($_SESSION['flash_erreur']) ?></div><?php unset($_SESSION['flash_erreur']); endif; ?>
            <?php if (!$ticketValide): ?>
            <?php if ($erreurTicket): ?><div class="alert alert-erreur"><?= e($erreurTicket) ?></div><?php endif; ?>
            <form method="post" class="form-pro" id="form-ticket">
                <input type="hidden" name="etape" value="ticket">
                <fieldset>
                    <legend>Numéro de ticket</legend>
                    <div class="form-group">
                        <label for="ticket">Numéro de ticket <span class="req">*</span></label>
                        <input type="text" name="ticket" id="ticket" required autocomplete="off" autocapitalize="characters" maxlength="12"
                               value="<?= e($_POST['ticket'] ?? '') ?>" style="text-transform:uppercase;font-size:1.25rem;letter-spacing:2px;font-weight:700;">
                        <div class="help-text">Le numéro est inscrit sur votre ticket. Sans ticket valide, l'inscription n'est pas possible. Un ticket = un participant.</div>
                    </div>
                </fieldset>
                <button type="submit" class="btn btn-primaire btn-block btn-envoi"><span>Vérifier mon ticket</span><i aria-hidden="true">→</i></button>
            </form>
            <?php else: ?>
            <div class="alert alert-succes">Ticket <strong><?= e($ticketValide) ?></strong> vérifié. Complétez maintenant votre inscription. <a href="<?= BASE_URL ?>/inscription_seminariste?changer_ticket=1" style="margin-left:6px;">Changer de ticket</a></div>
            <form method="post" enctype="multipart/form-data" novalidate class="form-pro" id="form-inscription">
                <fieldset>
                    <legend>Numéro de ticket</legend>
                    <div class="form-group">
                        <label>Numéro de ticket <span class="req">*</span></label>
                        <input type="text" value="<?= e($ticketValide) ?>" readonly style="font-weight:700;letter-spacing:2px;background:#f3f6f4;">
                    </div>
                </fieldset>
                <fieldset>
                    <legend>Identité</legend>
                    <div class="form-group">
                        <label>Nom et prénoms <span class="req">*</span></label>
                        <input type="text" name="nom_prenoms" required value="<?= e($_POST['nom_prenoms'] ?? '') ?>">
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Genre <span class="req">*</span></label>
                            <div class="radio-group">
                                <label><input type="radio" name="genre" value="Masculin" required <?= (($_POST['genre'] ?? '') === 'Masculin') ? 'checked' : '' ?>> Masculin</label>
                                <label><input type="radio" name="genre" value="Féminin" <?= (($_POST['genre'] ?? '') === 'Féminin') ? 'checked' : '' ?>> Féminin</label>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Âge <span class="req">*</span></label>
                            <input type="number" name="age" min="5" max="100" required value="<?= e($_POST['age'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Niveau d'études <span class="req">*</span></label>
                        <input type="text" name="niveau_etude" placeholder="Ex : CM2, 3ème, Terminale, Licence 2..." required value="<?= e($_POST['niveau_etude'] ?? '') ?>" style="text-transform: uppercase;">
                    </div>
                    <div class="form-group">
                        <label>Lieu de résidence <span class="req">*</span></label>
                        <input type="text" name="lieu_residence" required value="<?= e($_POST['lieu_residence'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Contact (téléphone) <span class="req">*</span></label>
                        <input type="tel" name="contact" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" autocomplete="tel" title="Chiffres uniquement (10 chiffres)" required value="<?= e($_POST['contact'] ?? '') ?>">
                    </div>
                </fieldset>

                <fieldset>
                    <legend>Sous-comité</legend>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Anyama <span class="req">*</span></label>
                            <select name="anyama" id="anyama" required>
                                <option value="">- Choisir -</option>
                                <option value="Anyama 1" <?= (($_POST['anyama'] ?? '') === 'Anyama 1') ? 'selected' : '' ?>>Anyama 1</option>
                                <option value="Anyama 2" <?= (($_POST['anyama'] ?? '') === 'Anyama 2') ? 'selected' : '' ?>>Anyama 2</option>
                                <option value="<?= e(ANYAMA_EXTERIEUR) ?>" <?= (($_POST['anyama'] ?? '') === ANYAMA_EXTERIEUR) ? 'selected' : '' ?>>Autre (personne venant de l'extérieur)</option>
                            </select>
                        </div>
                        <div class="form-group" id="section_groupe">
                            <label>Section <span class="req">*</span></label>
                            <select name="section" id="section" required>
                                <option value="">- Choisir une section -</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-group" id="section_autre_wrap" style="display:none;">
                        <label id="section_autre_label">Précisez le nom de la section <span class="req">*</span></label>
                        <input type="text" name="section_autre" value="<?= e($_POST['section_autre'] ?? '') ?>">
                    </div>
                    <div class="help-text">Le sous-comité choisi ci-dessus n'est jamais modifié automatiquement. En revanche, jusqu'à <?= AGE_PEPINIERE_SEUIL ?> ans inclus, le <strong>dortoir</strong> attribué sera automatiquement <strong>Pépinière</strong> (voir section suivante).</div>
                </fieldset>

                <fieldset>
                    <legend>Santé</legend>
                    <div class="form-group">
                        <label>Maladie / allergie connue</label>
                        <select name="maladie" id="maladie">
                            <?php foreach (['Aucune', 'Paludisme', 'Asthme', 'Allergie', 'Autre'] as $m): ?>
                                <option value="<?= $m ?>" <?= (($_POST['maladie'] ?? 'Aucune') === $m) ? 'selected' : '' ?>><?= $m ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" id="maladie_autre_wrap">
                        <label>Précisez</label>
                        <input type="text" name="maladie_autre" value="<?= e($_POST['maladie_autre'] ?? '') ?>">
                    </div>
                </fieldset>

                <fieldset>
                    <legend>Contact d'urgence (parent / tuteur)</legend>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Nom du parent/tuteur <span class="req">*</span></label>
                            <input type="text" name="parent_nom" required value="<?= e($_POST['parent_nom'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label>Lien de parenté</label>
                            <input type="text" name="parent_lien" placeholder="Ex : Père, Mère, Tuteur..." value="<?= e($_POST['parent_lien'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Contact du parent/tuteur <span class="req">*</span></label>
                        <input type="tel" name="parent_contact" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" autocomplete="tel" title="Chiffres uniquement (10 chiffres)" required value="<?= e($_POST['parent_contact'] ?? '') ?>">
                    </div>
                </fieldset>

                <fieldset>
                    <legend>Photo</legend>
                    <div class="form-group">
                        <label>Photo d'identité <span class="req">*</span></label>
                        <input type="file" name="photo" accept="image/*" required>
                        <div class="help-text">Photo claire, visage bien visible (jpg, png, webp - 5 Mo max). Elle servira à votre badge.</div>
                        <img id="apercu-photo" alt="Aperçu de la photo" style="display:none;">
                    </div>
                </fieldset>

                <p class="help-text" style="margin-bottom:12px;">Après la validation, vous arrivez directement sur votre page : vos identifiants, votre fiche et le paiement en espèces (<strong><?= number_format(FRAIS_PARTICIPATION, 0, ',', ' ') ?> FCFA</strong>) s'affichent ensemble.</p>
                <button type="submit" class="btn btn-primaire btn-block btn-envoi" id="btn-valider"><span>Valider mon inscription</span><i aria-hidden="true">→</i></button>
                <p class="form-note">Paiement en espèces · <?= number_format(FRAIS_PARTICIPATION, 0, ',', ' ') ?> FCFA, à remettre à la commission Finance</p>
            </form>
            <?php endif; ?>
        <?php endif; ?>
        </div>
    </div>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
