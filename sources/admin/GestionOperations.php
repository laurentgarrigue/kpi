<?php

/**/
include_once('../commun/MyPage.php');
include_once('../commun/MyBdd.php');
include_once('../commun/MyTools.php');
include_once('../commun/MyConfig.php');

include('pclzip.lib.php');


class GestionOperations extends MyPageSecure
{
	var $myBdd;
	var $m_arrayinfo = array();
	var $m_duplicate_file;

	function Load()
	{
		$myBdd = $this->myBdd;

		$idEvenement = (int) utyGetSession('idEvenement', -1);

		$saisonEnCours = $myBdd->GetActiveSaison();
		$this->m_tpl->assign('saisonEnCours', $saisonEnCours);
		$this->m_tpl->assign('profile', $_SESSION['Profile']);

		// Chargement des Evenements
		$arrayEvenement = array();

		$sql  = "SELECT Id, Libelle, Lieu, Date_debut, Date_fin, Publication, app
			FROM kp_evenement
			ORDER BY Date_debut DESC, Libelle DESC ";

		$arrayEvenement = array();
		foreach ($myBdd->pdo->query($sql) as $row) {
			$StdOrSelected = 'Std';
			if ($idEvenement == $row['Id'])
				$StdOrSelected = 'Selected';

			if ($_SESSION['lang'] == 'fr') {
				$row['Date_debut'] = utyDateUsToFr($row['Date_debut']);
				$row['Date_fin'] = utyDateUsToFr($row['Date_fin']);
			}

			array_push($arrayEvenement, array(
				'Id' => $row['Id'],
				'Libelle' => $row['Libelle'],
				'Lieu' => $row['Lieu'],
				'Date_debut' => $row['Date_debut'],
				'Date_fin' => $row['Date_fin'],
				'StdOrSelected' => $StdOrSelected,
			));
		}
		$this->m_tpl->assign('arrayEvenement', $arrayEvenement);

		// Chargement des Saisons pour gestion des saisons
		$sql  = "SELECT Code, Etat, Nat_debut, Nat_fin, Inter_debut, Inter_fin
			FROM kp_saison
			WHERE Code > '1900'
			ORDER BY Code DESC ";

		$arraySaison = array();
		foreach ($myBdd->pdo->query($sql) as $row) {
			if ($row['Etat'] == 'A') {
				$saisonActive = $row['Code'];
			}
			if (utyGetSession('lang') == 'en') {
				$row['Nat_debut'] = utyDateUsToFr($row['Nat_debut']);
				$row['Nat_fin'] = utyDateUsToFr($row['Nat_fin']);
				$row['Inter_debut'] = utyDateUsToFr($row['Inter_debut']);
				$row['Inter_fin'] = utyDateUsToFr($row['Inter_fin']);
			}
			array_push(
				$arraySaison,
				array(
					'Code' => $row['Code'], 'Etat' => $row['Etat'],
					'Nat_debut' => $row['Nat_debut'],
					'Nat_fin' => $row['Nat_fin'],
					'Inter_debut' => $row['Inter_debut'],
					'Inter_fin' => $row['Inter_fin']
				)
			);
		}

		$this->m_tpl->assign('arraySaison', $arraySaison);
		$this->m_tpl->assign('saisonActive', $saisonActive);

		$AuthSaison = utyGetSession('AuthSaison', '');
		$this->m_tpl->assign('AuthSaison', $AuthSaison);

		// Ne plus charger les compétitions par défaut - elles seront chargées dynamiquement via AJAX
		// quand l'utilisateur sélectionne une saison source
		$arrayCompetition = array();
		$this->m_tpl->assign('arrayCompetitionCopy', $arrayCompetition);

	}

	function SetActiveSaison()
	{
		$codeSaison = utyGetPost('ParamCmd', '');
		if (strlen($codeSaison) == 0)
			return;

		$myBdd = $this->myBdd;

		$sql  = "UPDATE kp_saison
			SET Etat = 'I'
			WHERE Etat = 'A' ";
		$myBdd->pdo->exec($sql);

		$sql = "UPDATE kp_saison
			SET Etat = 'A'
			WHERE Code = ? ";
		$stmt = $myBdd->pdo->prepare($sql);
		$stmt->execute(array($codeSaison));

		$myBdd->utyJournal('Change Saison Active', $codeSaison);
	}

	function AddSaison()
	{
		$newSaison = utyGetPost('newSaison', '');
		$newSaisonDN = utyDateFrToUs(utyGetPost('newSaisonDN', ''));
		$newSaisonFN = utyDateFrToUs(utyGetPost('newSaisonFN', ''));
		$newSaisonDI = utyDateFrToUs(utyGetPost('newSaisonDI', ''));
		$newSaisonFI = utyDateFrToUs(utyGetPost('newSaisonFI', ''));

		if (strlen($newSaison) == 0)
			return;

		$myBdd = $this->myBdd;

		$sql  = "INSERT INTO kp_saison (Code ,Etat ,Nat_debut ,Nat_fin ,Inter_debut ,Inter_fin)
			VALUES (?, ?, ?, ?, ?, ?) ";
		$stmt = $myBdd->pdo->prepare($sql);
		$stmt->execute(array(
			$newSaison, 'I', $newSaisonDN, $newSaisonFN, $newSaisonDI, $newSaisonFI
		));

		$myBdd->utyJournal('Ajout Saison', $newSaison);
	}

	function FusionJoueurs()
	{
		$myBdd = $this->myBdd;
		$numFusionSource = utyGetPost('numFusionSource', 0);
		$numFusionCible = utyGetPost('numFusionCible', 0);

		try {
			$myBdd->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			$myBdd->pdo->beginTransaction();

			// buts et cartons
			$sql  = "UPDATE kp_match_detail
				SET Competiteur = ?
				WHERE Competiteur = ? ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numFusionCible, $numFusionSource));

			// compos matchs
			// D'abord supprimer les doublons si source et target sont dans le même match
			$sql = "DELETE mj_source FROM kp_match_joueur mj_source
				INNER JOIN kp_match_joueur mj_target
					ON mj_source.Id_match = mj_target.Id_match
				WHERE mj_source.Matric = ?
				AND mj_target.Matric = ?";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numFusionSource, $numFusionCible));

			// Puis mettre à jour les autres entrées
			$sql  = "UPDATE kp_match_joueur
				SET Matric = ?
				WHERE Matric = ? ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numFusionCible, $numFusionSource));

			// scrutineering (contrôle) - Étape 1: Sauvegarder les données du source dans une table temporaire
			// On doit faire ça AVANT de modifier kp_competition_equipe_joueur car la FK empêche la modification
			// On supprime et recrée la table pour éviter les duplications
			$sql = "DROP TEMPORARY TABLE IF EXISTS temp_scrutineering_fusion";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute();

			$sql = "CREATE TEMPORARY TABLE temp_scrutineering_fusion (
				id_equipe INT PRIMARY KEY,
				kayak_status INT,
				kayak_print INT,
				vest_status INT,
				vest_print INT,
				helmet_status INT,
				helmet_print INT,
				paddle_count INT,
				paddle_print INT,
				comment TEXT
			)";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute();

			// Copier les données du TARGET dans la table temporaire en premier
			$sql = "INSERT INTO temp_scrutineering_fusion (id_equipe, kayak_status, kayak_print, vest_status, vest_print, helmet_status, helmet_print, paddle_count, paddle_print, comment)
				SELECT id_equipe, kayak_status, kayak_print, vest_status, vest_print, helmet_status, helmet_print, paddle_count, paddle_print, comment
				FROM kp_scrutineering
				WHERE matric = ?";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numFusionCible));

			// Puis copier les données du SOURCE et fusionner avec celles du target si même équipe
			$sql = "INSERT INTO temp_scrutineering_fusion (id_equipe, kayak_status, kayak_print, vest_status, vest_print, helmet_status, helmet_print, paddle_count, paddle_print, comment)
				SELECT id_equipe, kayak_status, kayak_print, vest_status, vest_print, helmet_status, helmet_print, paddle_count, paddle_print, comment
				FROM kp_scrutineering
				WHERE matric = ?
				ON DUPLICATE KEY UPDATE
					kayak_status = CASE WHEN temp_scrutineering_fusion.kayak_status IS NULL OR temp_scrutineering_fusion.kayak_status = 0 THEN VALUES(kayak_status) ELSE temp_scrutineering_fusion.kayak_status END,
					kayak_print = CASE WHEN temp_scrutineering_fusion.kayak_print IS NULL OR temp_scrutineering_fusion.kayak_print = 0 THEN VALUES(kayak_print) ELSE temp_scrutineering_fusion.kayak_print END,
					vest_status = CASE WHEN temp_scrutineering_fusion.vest_status IS NULL OR temp_scrutineering_fusion.vest_status = 0 THEN VALUES(vest_status) ELSE temp_scrutineering_fusion.vest_status END,
					vest_print = CASE WHEN temp_scrutineering_fusion.vest_print IS NULL OR temp_scrutineering_fusion.vest_print = 0 THEN VALUES(vest_print) ELSE temp_scrutineering_fusion.vest_print END,
					helmet_status = CASE WHEN temp_scrutineering_fusion.helmet_status IS NULL OR temp_scrutineering_fusion.helmet_status = 0 THEN VALUES(helmet_status) ELSE temp_scrutineering_fusion.helmet_status END,
					helmet_print = CASE WHEN temp_scrutineering_fusion.helmet_print IS NULL OR temp_scrutineering_fusion.helmet_print = 0 THEN VALUES(helmet_print) ELSE temp_scrutineering_fusion.helmet_print END,
					paddle_count = CASE WHEN temp_scrutineering_fusion.paddle_count IS NULL OR temp_scrutineering_fusion.paddle_count = 0 THEN VALUES(paddle_count) ELSE temp_scrutineering_fusion.paddle_count END,
					paddle_print = CASE WHEN temp_scrutineering_fusion.paddle_print IS NULL OR temp_scrutineering_fusion.paddle_print = 0 THEN VALUES(paddle_print) ELSE temp_scrutineering_fusion.paddle_print END,
					comment = CASE
						WHEN temp_scrutineering_fusion.comment IS NULL OR temp_scrutineering_fusion.comment = '' THEN VALUES(comment)
						WHEN VALUES(comment) IS NULL OR VALUES(comment) = '' THEN temp_scrutineering_fusion.comment
						ELSE CONCAT(temp_scrutineering_fusion.comment, ' | ', VALUES(comment))
					END";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numFusionSource));

			// Étape 2: Supprimer les entrées de scrutineering du source ET du target (libère les contraintes FK)
			$sql = "DELETE FROM kp_scrutineering WHERE matric IN (?, ?)";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numFusionSource, $numFusionCible));

			// Étape 3a: Supprimer les doublons dans kp_competition_equipe_joueur
			// Si source et target sont dans la même équipe, on supprime le source
			$sql = "DELETE cej_source FROM kp_competition_equipe_joueur cej_source
				INNER JOIN kp_competition_equipe_joueur cej_target
					ON cej_source.Id_equipe = cej_target.Id_equipe
				WHERE cej_source.Matric = :source
				AND cej_target.Matric = :cible";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute([
				':source' => $numFusionSource,
				':cible' => $numFusionCible
			]);

			// Étape 3b: Mettre à jour les autres entrées (où source et target ne sont pas dans la même équipe)
			$sql = "UPDATE kp_competition_equipe_joueur cej,
                kp_licence lc
                SET cej.Matric = :cible, cej.Nom = lc.Nom,
                    cej.Prenom = lc.Prenom, cej.Sexe = lc.Sexe
                WHERE cej.Matric = :source
                AND lc.Matric = :cible2 ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute([
				':cible' => $numFusionCible,
				':cible2' => $numFusionCible,
				':source' => $numFusionSource
			]);

			// Étape 4: Fusionner les données de scrutineering depuis la table temporaire
			$sql = "INSERT INTO kp_scrutineering (id_equipe, matric, kayak_status, kayak_print, vest_status, vest_print, helmet_status, helmet_print, paddle_count, paddle_print, comment)
				SELECT t.id_equipe, :cible, t.kayak_status, t.kayak_print, t.vest_status, t.vest_print, t.helmet_status, t.helmet_print, t.paddle_count, t.paddle_print, t.comment
				FROM temp_scrutineering_fusion t
				ON DUPLICATE KEY UPDATE
					kayak_status = VALUES(kayak_status),
					kayak_print = VALUES(kayak_print),
					vest_status = VALUES(vest_status),
					vest_print = VALUES(vest_print),
					helmet_status = VALUES(helmet_status),
					helmet_print = VALUES(helmet_print),
					paddle_count = VALUES(paddle_count),
					paddle_print = VALUES(paddle_print),
					comment = CASE
						WHEN kp_scrutineering.comment IS NULL OR kp_scrutineering.comment = '' THEN VALUES(comment)
						WHEN VALUES(comment) IS NULL OR VALUES(comment) = '' THEN kp_scrutineering.comment
						ELSE CONCAT(kp_scrutineering.comment, ' | ', VALUES(comment))
					END";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute([':cible' => $numFusionCible]);

			// Nettoyer la table temporaire pour la prochaine fusion
			$sql = "DROP TEMPORARY TABLE IF EXISTS temp_scrutineering_fusion";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute();

			// arbitre principal
			$sql  = "UPDATE kp_match
				SET Matric_arbitre_principal = ?
				WHERE Matric_arbitre_principal = ? ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numFusionCible, $numFusionSource));

			// arbitre secondaire
			$sql  = "UPDATE kp_match
				SET Matric_arbitre_secondaire = ?
				WHERE Matric_arbitre_secondaire = ? ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numFusionCible, $numFusionSource));

			// Secretaire
			$sql  = "UPDATE kp_match
				SET Secretaire = REPLACE(Secretaire, :source, :cible)
				WHERE Secretaire LIKE :source2 ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array(
				':cible' => '(' . $numFusionCible . ')',
				':source' => '(' . $numFusionSource . ')',
				':source2' => '%(' . $numFusionSource . ')%'
			));

			// Chronometre
			$sql  = "UPDATE kp_match
				SET Chronometre = REPLACE(Chronometre, :source, :cible)
				WHERE Chronometre LIKE :source2 ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array(
				':cible' => '(' . $numFusionCible . ')',
				':source' => '(' . $numFusionSource . ')',
				':source2' => '%(' . $numFusionSource . ')%'
			));

			// Timeshoot
			$sql  = "UPDATE kp_match
				SET Timeshoot = REPLACE(Timeshoot, :source, :cible)
				WHERE Timeshoot LIKE :source2 ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array(
				':cible' => '(' . $numFusionCible . ')',
				':source' => '(' . $numFusionSource . ')',
				':source2' => '%(' . $numFusionSource . ')%'
			));

			// Ligne1
			$sql  = "UPDATE kp_match
				SET Ligne1 = REPLACE(Ligne1, :source, :cible)
				WHERE Ligne1 LIKE :source2 ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array(
				':cible' => '(' . $numFusionCible . ')',
				':source' => '(' . $numFusionSource . ')',
				':source2' => '%(' . $numFusionSource . ')%'
			));

			// Ligne2
			$sql  = "UPDATE kp_match
				SET Ligne2 = REPLACE(Ligne2, :source, :cible)
				WHERE Ligne2 LIKE :source2 ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array(
				':cible' => '(' . $numFusionCible . ')',
				':source' => '(' . $numFusionSource . ')',
				':source2' => '%(' . $numFusionSource . ')%'
			));

			// TODO: changer noms (et matric) des lignes, arbitres, officiels...
			// Suppression des tables enfants AVANT la licence (contraintes FK)

			// Supprimer l'arbitre source
			$sql = "DELETE FROM kp_arbitre
				WHERE Matric = ?";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numFusionSource));

			// Supprimer la recherche de licence source
			$sql = "DELETE FROM kp_recherche_licence
				WHERE Matric = ?";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numFusionSource));

			// Suppression de la licence
			$sql  = "DELETE FROM kp_licence
				WHERE Matric = ?; ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numFusionSource));

			$myBdd->pdo->commit();
		} catch (Exception $e) {
			$myBdd->pdo->rollBack();
			utySendMail("[KPI] Erreur SQL", "Fusion Joueurs" . '\r\n' . $e->getMessage());
			array_push($this->m_arrayinfo, "Erreur lors de la fusion de joueurs : " . $e->getMessage());

			return;
		}

		$myBdd->utyJournal('Fusion Joueurs', $myBdd->GetActiveSaison(), utyGetSession('codeCompet'), null, null, null, $numFusionSource . ' => ' . $numFusionCible);
		array_push($this->m_arrayinfo, 'Fusion Joueurs : ' . $numFusionSource . ' => ' . $numFusionCible);
		return;
	}

	function FusionAutomatiqueLicenciesNonFederaux()
	{
		$myBdd = $this->myBdd;
		$nbFusions = 0;
		$fusionDetails = array();

		try {
			$myBdd->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

			// Trouver tous les doublons de licenciés non fédéraux (Matric > 2000000)
			// ayant les mêmes Nom, Prenom et Numero_club
			$sql = "SELECT
						l.Nom,
						l.Prenom,
						l.Numero_club,
						l.Club,
						GROUP_CONCAT(l.Matric ORDER BY l.Matric SEPARATOR ',') as Matricules,
						COUNT(*) as NbDoublons
					FROM kp_licence l
					WHERE l.Matric > 2000000
					GROUP BY l.Nom, l.Prenom, l.Numero_club
					HAVING COUNT(*) > 1
					ORDER BY l.Nom, l.Prenom";

			$stmt = $myBdd->pdo->query($sql);
			$groupesDoublons = $stmt->fetchAll(PDO::FETCH_ASSOC);

			if (empty($groupesDoublons)) {
				array_push($this->m_arrayinfo, 'Aucun doublon de licencié non fédéral trouvé.');
				return;
			}

			// Pour chaque groupe de doublons
			foreach ($groupesDoublons as $groupe) {
				$matricules = explode(',', $groupe['Matricules']);

				// Récupérer les détails complets de chaque licencié du groupe
				$placeholders = implode(',', array_fill(0, count($matricules), '?'));
				$sql = "SELECT
							l.Matric,
							l.Nom,
							l.Prenom,
							l.Naissance,
							l.Numero_club,
							l.Club,
							l.Reserve as Numero_ICF,
							l.Origine as Saison,
							a.arbitre,
							a.niveau as Niveau_arbitre
						FROM kp_licence l
						LEFT JOIN kp_arbitre a ON l.Matric = a.Matric
						WHERE l.Matric IN ($placeholders)
						ORDER BY
							-- Prioriser celui qui a un numéro ICF
							CASE WHEN l.Reserve IS NOT NULL AND l.Reserve != '' THEN 0 ELSE 1 END,
							-- Puis celui qui a une date de naissance valide
							CASE WHEN l.Naissance IS NOT NULL AND l.Naissance != '0000-00-00' AND l.Naissance != '' THEN 0 ELSE 1 END,
							-- Puis celui qui a une qualification d'arbitre
							CASE WHEN a.arbitre IS NOT NULL AND a.arbitre != '' THEN 0 ELSE 1 END,
							-- Puis la saison la plus récente
							l.Origine DESC,
							-- En dernier recours, le plus petit matricule
							l.Matric ASC
						LIMIT 1";

				$stmtCible = $myBdd->pdo->prepare($sql);
				$stmtCible->execute($matricules);
				$cible = $stmtCible->fetch(PDO::FETCH_ASSOC);

				if (!$cible) {
					continue;
				}

				$numFusionCible = $cible['Matric'];

				// Récupérer tous les licenciés du groupe sauf la cible
				$sql = "SELECT
							l.Matric,
							l.Naissance,
							l.Reserve as Numero_ICF,
							l.Origine as Saison,
							a.arbitre,
							a.niveau as Niveau_arbitre
						FROM kp_licence l
						LEFT JOIN kp_arbitre a ON l.Matric = a.Matric
						WHERE l.Matric IN ($placeholders)
						AND l.Matric != ?";

				$params = array_merge($matricules, array($numFusionCible));
				$stmtSources = $myBdd->pdo->prepare($sql);
				$stmtSources->execute($params);
				$sources = $stmtSources->fetchAll(PDO::FETCH_ASSOC);

				// Avant de fusionner, vérifier si on doit mettre à jour certaines informations de la cible
				$updateCible = array();

				// Si la cible n'a pas de date de naissance valide, chercher la meilleure parmi les sources
				if (empty($cible['Naissance']) || $cible['Naissance'] == '0000-00-00' || $cible['Naissance'] == '') {
					foreach ($sources as $source) {
						if (!empty($source['Naissance']) && $source['Naissance'] != '0000-00-00' && $source['Naissance'] != '') {
							$updateCible['Naissance'] = $source['Naissance'];
							break;
						}
					}
				}

				// Si la cible n'a pas de numéro ICF, chercher parmi les sources
				if (empty($cible['Numero_ICF'])) {
					foreach ($sources as $source) {
						if (!empty($source['Numero_ICF'])) {
							$updateCible['Reserve'] = $source['Numero_ICF'];
							break;
						}
					}
				}

				// Si la cible n'a pas de qualification d'arbitre, chercher parmi les sources
				if (empty($cible['arbitre'])) {
					foreach ($sources as $source) {
						if (!empty($source['arbitre'])) {
							// Copier les informations d'arbitre
							$sqlCopyArb = "INSERT INTO kp_arbitre (Matric, regional, interregional, national, international, arbitre, livret, niveau, saison)
										   SELECT :cible, regional, interregional, national, international, arbitre, livret, niveau, saison
										   FROM kp_arbitre
										   WHERE Matric = :source
										   ON DUPLICATE KEY UPDATE
										   regional = VALUES(regional),
										   interregional = VALUES(interregional),
										   national = VALUES(national),
										   international = VALUES(international),
										   arbitre = VALUES(arbitre),
										   livret = VALUES(livret),
										   niveau = VALUES(niveau),
										   saison = VALUES(saison)";
							$stmtCopyArb = $myBdd->pdo->prepare($sqlCopyArb);
							$stmtCopyArb->execute(array(':cible' => $numFusionCible, ':source' => $source['Matric']));
							break;
						}
					}
				}

				// Mettre à jour la cible avec les informations manquantes
				if (!empty($updateCible)) {
					$setClauses = array();
					$params = array();
					foreach ($updateCible as $field => $value) {
						$setClauses[] = "$field = ?";
						$params[] = $value;
					}
					$params[] = $numFusionCible;

					$sqlUpdate = "UPDATE kp_licence SET " . implode(', ', $setClauses) . " WHERE Matric = ?";
					$stmtUpdate = $myBdd->pdo->prepare($sqlUpdate);
					$stmtUpdate->execute($params);
				}

				// Maintenant fusionner chaque source vers la cible
				foreach ($sources as $source) {
					$numFusionSource = $source['Matric'];

					$myBdd->pdo->beginTransaction();

					// buts et cartons
					$sql = "UPDATE kp_match_detail
						SET Competiteur = ?
						WHERE Competiteur = ?";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array($numFusionCible, $numFusionSource));

					// compos matchs
					// D'abord supprimer les doublons si source et target sont dans le même match
					$sql = "DELETE mj_source FROM kp_match_joueur mj_source
						INNER JOIN kp_match_joueur mj_target
							ON mj_source.Id_match = mj_target.Id_match
						WHERE mj_source.Matric = ?
						AND mj_target.Matric = ?";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array($numFusionSource, $numFusionCible));

					// Puis mettre à jour les autres entrées
					$sql = "UPDATE kp_match_joueur
						SET Matric = ?
						WHERE Matric = ?";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array($numFusionCible, $numFusionSource));

					// scrutineering (contrôle) - Étape 1: Sauvegarder les données du source dans une table temporaire
					// On doit faire ça AVANT de modifier kp_competition_equipe_joueur car la FK empêche la modification
					// On supprime et recrée la table à chaque itération pour éviter les duplications
					$sql = "DROP TEMPORARY TABLE IF EXISTS temp_scrutineering_fusion";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute();

					$sql = "CREATE TEMPORARY TABLE temp_scrutineering_fusion (
						id_equipe INT PRIMARY KEY,
						kayak_status INT,
						kayak_print INT,
						vest_status INT,
						vest_print INT,
						helmet_status INT,
						helmet_print INT,
						paddle_count INT,
						paddle_print INT,
						comment TEXT
					)";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute();

					// Copier les données du TARGET dans la table temporaire en premier
					$sql = "INSERT INTO temp_scrutineering_fusion (id_equipe, kayak_status, kayak_print, vest_status, vest_print, helmet_status, helmet_print, paddle_count, paddle_print, comment)
						SELECT id_equipe, kayak_status, kayak_print, vest_status, vest_print, helmet_status, helmet_print, paddle_count, paddle_print, comment
						FROM kp_scrutineering
						WHERE matric = ?";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array($numFusionCible));

					// Puis copier les données du SOURCE et fusionner avec celles du target si même équipe
					$sql = "INSERT INTO temp_scrutineering_fusion (id_equipe, kayak_status, kayak_print, vest_status, vest_print, helmet_status, helmet_print, paddle_count, paddle_print, comment)
						SELECT id_equipe, kayak_status, kayak_print, vest_status, vest_print, helmet_status, helmet_print, paddle_count, paddle_print, comment
						FROM kp_scrutineering
						WHERE matric = ?
						ON DUPLICATE KEY UPDATE
							kayak_status = CASE WHEN temp_scrutineering_fusion.kayak_status IS NULL OR temp_scrutineering_fusion.kayak_status = 0 THEN VALUES(kayak_status) ELSE temp_scrutineering_fusion.kayak_status END,
							kayak_print = CASE WHEN temp_scrutineering_fusion.kayak_print IS NULL OR temp_scrutineering_fusion.kayak_print = 0 THEN VALUES(kayak_print) ELSE temp_scrutineering_fusion.kayak_print END,
							vest_status = CASE WHEN temp_scrutineering_fusion.vest_status IS NULL OR temp_scrutineering_fusion.vest_status = 0 THEN VALUES(vest_status) ELSE temp_scrutineering_fusion.vest_status END,
							vest_print = CASE WHEN temp_scrutineering_fusion.vest_print IS NULL OR temp_scrutineering_fusion.vest_print = 0 THEN VALUES(vest_print) ELSE temp_scrutineering_fusion.vest_print END,
							helmet_status = CASE WHEN temp_scrutineering_fusion.helmet_status IS NULL OR temp_scrutineering_fusion.helmet_status = 0 THEN VALUES(helmet_status) ELSE temp_scrutineering_fusion.helmet_status END,
							helmet_print = CASE WHEN temp_scrutineering_fusion.helmet_print IS NULL OR temp_scrutineering_fusion.helmet_print = 0 THEN VALUES(helmet_print) ELSE temp_scrutineering_fusion.helmet_print END,
							paddle_count = CASE WHEN temp_scrutineering_fusion.paddle_count IS NULL OR temp_scrutineering_fusion.paddle_count = 0 THEN VALUES(paddle_count) ELSE temp_scrutineering_fusion.paddle_count END,
							paddle_print = CASE WHEN temp_scrutineering_fusion.paddle_print IS NULL OR temp_scrutineering_fusion.paddle_print = 0 THEN VALUES(paddle_print) ELSE temp_scrutineering_fusion.paddle_print END,
							comment = CASE
								WHEN temp_scrutineering_fusion.comment IS NULL OR temp_scrutineering_fusion.comment = '' THEN VALUES(comment)
								WHEN VALUES(comment) IS NULL OR VALUES(comment) = '' THEN temp_scrutineering_fusion.comment
								ELSE CONCAT(temp_scrutineering_fusion.comment, ' | ', VALUES(comment))
							END";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array($numFusionSource));

					// Étape 2: Supprimer les entrées de scrutineering du source ET du target (libère les contraintes FK)
					$sql = "DELETE FROM kp_scrutineering WHERE matric IN (?, ?)";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array($numFusionSource, $numFusionCible));

					// Étape 3a: Supprimer les doublons dans kp_competition_equipe_joueur
					// Si source et target sont dans la même équipe, on supprime le source
					$sql = "DELETE cej_source FROM kp_competition_equipe_joueur cej_source
						INNER JOIN kp_competition_equipe_joueur cej_target
							ON cej_source.Id_equipe = cej_target.Id_equipe
						WHERE cej_source.Matric = :source
						AND cej_target.Matric = :cible";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute([
						':source' => $numFusionSource,
						':cible' => $numFusionCible
					]);

					// Étape 3b: Mettre à jour les autres entrées (où source et target ne sont pas dans la même équipe)
					$sql = "UPDATE kp_competition_equipe_joueur cej,
						kp_licence lc
						SET cej.Matric = :cible, cej.Nom = lc.Nom,
							cej.Prenom = lc.Prenom, cej.Sexe = lc.Sexe
						WHERE cej.Matric = :source
						AND lc.Matric = :cible2";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute([
						':cible' => $numFusionCible,
						':cible2' => $numFusionCible,
						':source' => $numFusionSource
					]);

					// Étape 4: Fusionner les données de scrutineering depuis la table temporaire
					$sql = "INSERT INTO kp_scrutineering (id_equipe, matric, kayak_status, kayak_print, vest_status, vest_print, helmet_status, helmet_print, paddle_count, paddle_print, comment)
						SELECT t.id_equipe, :cible, t.kayak_status, t.kayak_print, t.vest_status, t.vest_print, t.helmet_status, t.helmet_print, t.paddle_count, t.paddle_print, t.comment
						FROM temp_scrutineering_fusion t
						ON DUPLICATE KEY UPDATE
							kayak_status = VALUES(kayak_status),
							kayak_print = VALUES(kayak_print),
							vest_status = VALUES(vest_status),
							vest_print = VALUES(vest_print),
							helmet_status = VALUES(helmet_status),
							helmet_print = VALUES(helmet_print),
							paddle_count = VALUES(paddle_count),
							paddle_print = VALUES(paddle_print),
							comment = CASE
								WHEN kp_scrutineering.comment IS NULL OR kp_scrutineering.comment = '' THEN VALUES(comment)
								WHEN VALUES(comment) IS NULL OR VALUES(comment) = '' THEN kp_scrutineering.comment
								ELSE CONCAT(kp_scrutineering.comment, ' | ', VALUES(comment))
							END";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute([':cible' => $numFusionCible]);

					// Nettoyer la table temporaire pour la prochaine fusion
					$sql = "DROP TEMPORARY TABLE IF EXISTS temp_scrutineering_fusion";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute();

					// arbitre principal
					$sql = "UPDATE kp_match
						SET Matric_arbitre_principal = ?
						WHERE Matric_arbitre_principal = ?";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array($numFusionCible, $numFusionSource));

					// arbitre secondaire
					$sql = "UPDATE kp_match
						SET Matric_arbitre_secondaire = ?
						WHERE Matric_arbitre_secondaire = ?";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array($numFusionCible, $numFusionSource));

					// Secretaire
					$sql = "UPDATE kp_match
						SET Secretaire = REPLACE(Secretaire, :source, :cible)
						WHERE Secretaire LIKE :source2";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array(
						':cible' => '(' . $numFusionCible . ')',
						':source' => '(' . $numFusionSource . ')',
						':source2' => '%(' . $numFusionSource . ')%'
					));

					// Chronometre
					$sql = "UPDATE kp_match
						SET Chronometre = REPLACE(Chronometre, :source, :cible)
						WHERE Chronometre LIKE :source2";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array(
						':cible' => '(' . $numFusionCible . ')',
						':source' => '(' . $numFusionSource . ')',
						':source2' => '%(' . $numFusionSource . ')%'
					));

					// Timeshoot
					$sql = "UPDATE kp_match
						SET Timeshoot = REPLACE(Timeshoot, :source, :cible)
						WHERE Timeshoot LIKE :source2";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array(
						':cible' => '(' . $numFusionCible . ')',
						':source' => '(' . $numFusionSource . ')',
						':source2' => '%(' . $numFusionSource . ')%'
					));

					// Ligne1
					$sql = "UPDATE kp_match
						SET Ligne1 = REPLACE(Ligne1, :source, :cible)
						WHERE Ligne1 LIKE :source2";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array(
						':cible' => '(' . $numFusionCible . ')',
						':source' => '(' . $numFusionSource . ')',
						':source2' => '%(' . $numFusionSource . ')%'
					));

					// Ligne2
					$sql = "UPDATE kp_match
						SET Ligne2 = REPLACE(Ligne2, :source, :cible)
						WHERE Ligne2 LIKE :source2";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array(
						':cible' => '(' . $numFusionCible . ')',
						':source' => '(' . $numFusionSource . ')',
						':source2' => '%(' . $numFusionSource . ')%'
					));

					// Suppression des tables enfants AVANT la licence (contraintes FK)

					// Supprimer l'arbitre source
					$sql = "DELETE FROM kp_arbitre
						WHERE Matric = ?";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array($numFusionSource));

					// Supprimer la recherche de licence source
					$sql = "DELETE FROM kp_recherche_licence
						WHERE Matric = ?";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array($numFusionSource));

					// Suppression de la licence
					$sql = "DELETE FROM kp_licence
						WHERE Matric = ?";
					$stmt = $myBdd->pdo->prepare($sql);
					$stmt->execute(array($numFusionSource));

					$myBdd->pdo->commit();

					$nbFusions++;
					array_push($fusionDetails, $numFusionSource . ' => ' . $numFusionCible);
				}
			}
		} catch (Exception $e) {
			if ($myBdd->pdo->inTransaction()) {
				$myBdd->pdo->rollBack();
			}
			utySendMail("[KPI] Erreur SQL", "Fusion Automatique Licenciés Non Fédéraux\r\n" . $e->getMessage());
			error_log("Erreur lors de la fusion automatique des licenciés non fédéraux : " . $e->getMessage());
			array_push($this->m_arrayinfo, "Erreur lors de la fusion automatique : " . $e->getMessage());
			return;
		}

		if ($nbFusions > 0) {
			$myBdd->utyJournal('Fusion Auto Licenciés Non Fédéraux', $myBdd->GetActiveSaison(), utyGetSession('codeCompet'), null, null, null, $nbFusions . ' fusions effectuées');
			array_push($this->m_arrayinfo, '<strong>Fusion automatique terminée : ' . $nbFusions . ' licencié(s) fusionné(s)</strong>');
			foreach ($fusionDetails as $detail) {
				array_push($this->m_arrayinfo, '  - ' . $detail);
			}
		} else {
			array_push($this->m_arrayinfo, 'Aucune fusion effectuée.');
		}

		return;
	}

	function RenomEquipe()
	{
		$myBdd = $this->myBdd;
		$numRenomSource = utyGetPost('numRenomSource', 0);
		$RenomSource = utyGetPost('RenomSource', 0);
		$RenomCible = utyGetPost('RenomCible', 0);

		try {
			$myBdd->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			$myBdd->pdo->beginTransaction();

			$sql  = "UPDATE kp_equipe
				SET Libelle = ?
				WHERE Numero = ?; ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($RenomCible, $numRenomSource));

			$sql  = "UPDATE kp_competition_equipe
				SET Libelle = ?
				WHERE Numero = ?; ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($RenomCible, $numRenomSource));

			$myBdd->pdo->commit();
		} catch (Exception $e) {
			$myBdd->pdo->rollBack();
			utySendMail("[KPI] Erreur SQL", "Rename Equipe, $RenomSource => $RenomCible" . '\r\n' . $e->getMessage());
			array_push($this->m_arrayinfo, "Erreur lors du renommage d'équipe : " . $e->getMessage());

			return;
		}

		$myBdd->utyJournal('Rename Equipe', $myBdd->GetActiveSaison(), utyGetSession('codeCompet'), null, null, null, $RenomSource . ' => ' . $RenomCible);
		array_push($this->m_arrayinfo, 'Renommage Equipe : ' . $RenomSource . ' => ' . $RenomCible);
		return;
	}

	function FusionEquipes()
	{
		$myBdd = $this->myBdd;
		$numFusionEquipeSource = utyGetPost('numFusionEquipeSource', 0);
		$numFusionEquipeCible = utyGetPost('numFusionEquipeCible', 0);
		$FusionEquipeSource = utyGetPost('FusionEquipeSource', '');
		$FusionEquipeCible = utyGetPost('FusionEquipeCible', '');
		if ($numFusionEquipeSource == 0 or $numFusionEquipeCible == 0 or $FusionEquipeSource == '' or $FusionEquipeCible == '') {
			return;
		}

		try {
			$myBdd->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			$myBdd->pdo->beginTransaction();

			$sql = "UPDATE kp_competition_equipe
				SET `Numero` = ?,
				Libelle = ?
				WHERE Numero = ?; ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numFusionEquipeCible, $FusionEquipeCible, $numFusionEquipeSource));


			$sql = "DELETE FROM kp_equipe
				WHERE Numero = ?; ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numFusionEquipeSource));

			$myBdd->pdo->commit();
		} catch (Exception $e) {
			$myBdd->pdo->rollBack();
			utySendMail("[KPI] Erreur SQL", "Fusion Equipes, $FusionEquipeSource => $FusionEquipeCible" . '\r\n' . $e->getMessage());
			array_push($this->m_arrayinfo, "Erreur lors de la fusion d'équipes : " . $e->getMessage());
			return;
		}

		$myBdd->utyJournal('Fusion Equipes', $myBdd->GetActiveSaison(), utyGetSession('codeCompet'), null, null, null, $FusionEquipeSource . ' => ' . $FusionEquipeCible);
		array_push($this->m_arrayinfo, 'Fusion Equipes : ' . $FusionEquipeSource . ' => ' . $FusionEquipeCible);
		return;
	}

	function DeplaceEquipe()
	{
		$myBdd = $this->myBdd;
		$numDeplaceEquipeSource = utyGetPost('numDeplaceEquipeSource', 0);
		$numDeplaceEquipeCible = utyGetPost('numDeplaceEquipeCible', 0);
		if ($numDeplaceEquipeSource === 0) {
			return "Equipe source vide : $numDeplaceEquipeSource";
		} elseif ($numDeplaceEquipeCible === 0) {
			return "Club cible vide : $numDeplaceEquipeCible";
		}

		try {
			$myBdd->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			$myBdd->pdo->beginTransaction();

			$sql  = "UPDATE kp_competition_equipe
				SET Code_club = ?
				WHERE Numero = ?; ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numDeplaceEquipeCible, $numDeplaceEquipeSource));

			$sql  = "UPDATE kp_equipe
				SET Code_club = ?
				WHERE Numero = ?; ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($numDeplaceEquipeCible, $numDeplaceEquipeSource));

			$myBdd->pdo->commit();
		} catch (Exception $e) {
			$myBdd->pdo->rollBack();
			utySendMail("[KPI] Erreur SQL", "Déplacement Equipe, $numDeplaceEquipeSource => $numDeplaceEquipeCible" . '\r\n' . $e->getMessage());

			array_push($this->m_arrayinfo, "Erreur lors du déplacement d'équipe : " . $e->getMessage());
			return;
		}

		$myBdd->utyJournal('Déplacement Equipe', $myBdd->GetActiveSaison(), utyGetSession('codeCompet'), null, null, null, $numDeplaceEquipeSource . ' => ' . $numDeplaceEquipeCible);
		array_push($this->m_arrayinfo, 'Déplacement Equipe : ' . $numDeplaceEquipeSource . ' => ' . $numDeplaceEquipeCible);
		return;
	}

	function ChangeCode()
	{
		$myBdd = $this->myBdd;
		$changeCodeSource = utyGetPost('changeCodeSource', '');
		$changeCodeCible = strtoupper(utyGetPost('changeCodeCible', ''));
		$codeSaison = $myBdd->GetActiveSaison();
		$changeCodeAllSeason = utyGetPost('changeCodeAllSeason');
		$changeCodeExists = utyGetPost('changeCodeExists');

		if (
			strlen($changeCodeSource) < 2 ||
			strlen($changeCodeCible) < 2 ||
			$changeCodeSource === $changeCodeCible
		) {
			return 'Codes incorrects : ' . $changeCodeSource . ' ' . $changeCodeCible . ' ' . $codeSaison;
		}

		if ($changeCodeAllSeason === 'All') {
			$sql = "SELECT * FROM kp_competition
				WHERE Code = ?; ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($changeCodeSource));
			if ($stmt->rowCount() < 1) {
				return 'Code source incorrect !';
			}

			if ($changeCodeExists !== 'Exists') {
				$sql = "SELECT * FROM kp_competition
					WHERE Code = ?; ";
				$stmt = $myBdd->pdo->prepare($sql);
				$stmt->execute(array($changeCodeCible));
				if ($stmt->rowCount() >= 1) {
					return 'Code cible incorrect !';
				}
			}

			try {
				$myBdd->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
				$myBdd->pdo->beginTransaction();

				$myBdd->pdo->query("SET FOREIGN_KEY_CHECKS=0;");

				$sql = "UPDATE kp_competition
					SET Code = :cible
					WHERE Code = :source ; ";
				$stmt = $myBdd->pdo->prepare($sql);
				$stmt->execute(array(
					':source' => $changeCodeSource,
					':cible' => $changeCodeCible
				));

				$sql = "UPDATE kp_competition_equipe
					SET Code_compet = :cible
					WHERE Code_compet = :source ; ";
				$stmt = $myBdd->pdo->prepare($sql);
				$stmt->execute(array(
					':source' => $changeCodeSource,
					':cible' => $changeCodeCible
				));

				$sql = "UPDATE kp_journee
					SET Code_competition = :cible
					WHERE Code_competition = :source ; ";
				$stmt = $myBdd->pdo->prepare($sql);
				$stmt->execute(array(
					':source' => $changeCodeSource,
					':cible' => $changeCodeCible
				));

				$sql = "UPDATE kp_user
					SET Filtre_competition = REPLACE(Filtre_competition, :source, :cible),
						Filtre_competition_sql = REPLACE(Filtre_competition_sql, :source2, :cible2)
					WHERE Filtre_competition LIKE :source3 ; ";
				$stmt = $myBdd->pdo->prepare($sql);
				$stmt->execute(array(
					':source' => '|' . $changeCodeSource . '|',
					':cible' => '|' . $changeCodeCible . '|',
					':source2' => "'" . $changeCodeSource . "'",
					':cible2' => "'" . $changeCodeCible . "'",
					':source3' => '%|' . $changeCodeSource . '|%',
				));

				$myBdd->pdo->query("SET FOREIGN_KEY_CHECKS=1;");

				$myBdd->pdo->commit();
			} catch (Exception $e) {
				$myBdd->pdo->rollBack();
				utySendMail("[KPI] Erreur SQL", "Change code, $changeCodeSource => $changeCodeCible" . '\r\n' . $e->getMessage());

				return "La requête ne peut pas être exécutée !\\nCannot execute query!";
			}

			$myBdd->utyJournal('Change code', $codeSaison, utyGetSession('codeCompet'), null, null, null, 'All seasons : ' . $changeCodeSource . ' => ' . $changeCodeCible);
			array_push($this->m_arrayinfo, 'Code changé toutes saisons : ' . $changeCodeSource . ' => ' . $changeCodeCible);
			return;

		} else {

			$sql = "SELECT * FROM kp_competition
				WHERE Code = ?
				AND Code_saison = ?; ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($changeCodeSource, $codeSaison));
			if ($stmt->rowCount() != 1) {
				return 'Code source incorrect !';
			}

			$sql = "SELECT * FROM kp_competition
				WHERE Code = ?
				AND Code_saison = ?; ";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($changeCodeCible, $codeSaison));
			if ($stmt->rowCount() == 1) {
				return 'Code cible incorrect !';
			}

			try {
				$myBdd->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
				$myBdd->pdo->beginTransaction();

				$myBdd->pdo->query("SET FOREIGN_KEY_CHECKS=0;");

				$sql = "UPDATE kp_competition
					SET Code = :cible
					WHERE Code = :source
					AND Code_saison = :saison ; ";
				$stmt = $myBdd->pdo->prepare($sql);
				$stmt->execute(array(
					':source' => $changeCodeSource,
					':cible' => $changeCodeCible,
					':saison' => $codeSaison
				));

				$sql = "UPDATE kp_competition_equipe
					SET Code_compet = :cible
					WHERE Code_compet = :source
					AND Code_saison = :saison ; ";
				$stmt = $myBdd->pdo->prepare($sql);
				$stmt->execute(array(
					':source' => $changeCodeSource,
					':cible' => $changeCodeCible,
					':saison' => $codeSaison
				));

				$sql = "UPDATE kp_journee
					SET Code_competition = :cible
					WHERE Code_competition = :source
					AND Code_saison = :saison ; ";
				$stmt = $myBdd->pdo->prepare($sql);
				$stmt->execute(array(
					':source' => $changeCodeSource,
					':cible' => $changeCodeCible,
					':saison' => $codeSaison
				));

				$sql = "UPDATE kp_user
					SET Filtre_competition = REPLACE(Filtre_competition, :source, :cible),
						Filtre_competition_sql = REPLACE(Filtre_competition_sql, :source2, :cible2)
					WHERE Filtre_competition LIKE :source3
					AND (
						Filtre_saison LIKE :saison
						OR
						Filtre_saison = ''
					) ; ";
				$stmt = $myBdd->pdo->prepare($sql);
				$stmt->execute(array(
					':source' => '|' . $changeCodeSource . '|',
					':cible' => '|' . $changeCodeCible . '|',
					':source2' => "'" . $changeCodeSource . "'",
					':cible2' => "'" . $changeCodeCible . "'",
					':source3' => '%|' . $changeCodeSource . '|%',
					':saison' => '%|' . $codeSaison . '|%'
				));

				$myBdd->pdo->query("SET FOREIGN_KEY_CHECKS=1;");

				$myBdd->pdo->commit();
			} catch (Exception $e) {
				$myBdd->pdo->rollBack();
				utySendMail("[KPI] Erreur SQL", "Change code, $changeCodeSource => $changeCodeCible" . '\r\n' . $e->getMessage());
				array_push($this->m_arrayinfo, "Erreur lors du changement de code : " . $e->getMessage());

				return;
			}

			$myBdd->utyJournal('Change code', $codeSaison, utyGetSession('codeCompet'), null, null, null, $changeCodeSource . ' => ' . $changeCodeCible);
			return;
		}
	}

	function ChangeAuthSaison()
	{
		$AuthSaison = utyGetSession('AuthSaison');
		if ($AuthSaison == 'O')
			$AuthSaison = '';
		else
			$AuthSaison = 'O';
		$_SESSION['AuthSaison'] = $AuthSaison;
	}

	function PurgeCacheFiles()
	{
		$cacheDir = '../live/cache/';

		if (!is_dir($cacheDir)) {
			return 'Le dossier cache n\'existe pas.';
		}

		$now = time();
		$oneYearAgo = $now - (365 * 24 * 60 * 60);
		$twoYearsAgo = $now - (2 * 365 * 24 * 60 * 60);

		$deletedMatchFiles = 0;
		$deletedEventFiles = 0;
		$readMatchFiles = 0;

		// Parcourir les fichiers du dossier cache
		$files = scandir($cacheDir);

		foreach ($files as $file) {
			if ($file === '.' || $file === '..') {
				continue;
			}

			$readMatchFiles++;

			$filePath = $cacheDir . $file;

			// Vérifier que c'est bien un fichier
			if (!is_file($filePath)) {
				continue;
			}

			$fileTime = filemtime($filePath);

			// Vérifier les fichiers de match (plus d'1 an)
			if (preg_match('/^\d+_match_(chrono|score|global)\.json$/', $file)) {
				if ($fileTime < $oneYearAgo) {
					if (unlink($filePath)) {
						$deletedMatchFiles++;
					}
				}
			}

			// Vérifier les fichiers d'événement (plus de 2 ans)
			if (preg_match('/^event\d+_pitch\d+\.json$/', $file)) {
				if ($fileTime < $twoYearsAgo) {
					if (unlink($filePath)) {
						$deletedEventFiles++;
					}
				}
			}
		}

		array_push($this->m_arrayinfo, 'Purge du cache terminée.');
		array_push($this->m_arrayinfo, '- Fichiers de match lus : ' . $readMatchFiles);
		array_push($this->m_arrayinfo, '- Fichiers de match supprimés (> 1 an) : ' . $deletedMatchFiles);
		array_push($this->m_arrayinfo, '- Fichiers d\'événement supprimés (> 2 ans) : ' . $deletedEventFiles);

		return;
	}

	function ExportEvt($idEvenement) {

		$_SESSION['idEvenement'] = $idEvenement;

		$myBdd = $this->myBdd;

		$export = array();

		$sql  = "SELECT *
			FROM kp_evenement 
			WHERE Id = ?";
		$stmt = $myBdd->pdo->prepare($sql);
		$stmt->execute(array($idEvenement));
		$row_evenement = $stmt->fetch( PDO::FETCH_ASSOC );
		$export['kp_evenement'] = $row_evenement;

		$sql  = "SELECT *
			FROM kp_evenement_journee
			WHERE Id_evenement = ?";
		$stmt = $myBdd->pdo->prepare($sql);
		$stmt->execute(array($idEvenement));
		$rows_evenement_journee = $stmt->fetchAll( PDO::FETCH_ASSOC );
		$export['kp_evenement_journee'] = $rows_evenement_journee;

		// récupérer la liste des journées dans un tableau
		$array_journees = array();
		foreach ($rows_evenement_journee as $row) {
			$array_journees[] = $row['Id_journee'];
		}

		$rows_journee = array();
		if (!empty($array_journees)) {
			$placeholders = str_repeat('?,', count($array_journees) - 1) . '?';
			$sql  = "SELECT *
				FROM kp_journee
				WHERE Id IN ($placeholders)";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute($array_journees);
			$rows_journee = $stmt->fetchAll( PDO::FETCH_ASSOC );
		}
		$export['kp_journee'] = $rows_journee;

		$arrayCompetitions = [];
		foreach ($rows_journee as $row) {
			if (!in_array($row['Code_competition'], $arrayCompetitions)) {
				$arrayCompetitions[] = $row['Code_competition'];
			}
		}
		$evt_saison = isset($rows_journee[0]['Code_saison']) ? $rows_journee[0]['Code_saison'] : null;

		$rows_competition = array();
		$rows_competition_equipe = array();
		if (!empty($arrayCompetitions) && $evt_saison) {
			$placeholders = str_repeat('?,', count($arrayCompetitions) - 1) . '?';
			$sql = "SELECT *
				FROM kp_competition
				WHERE Code_saison = ?
				AND Code IN ($placeholders)";
			$stmt = $myBdd->pdo->prepare($sql);
			$params = array_merge(array($evt_saison), $arrayCompetitions);
			$stmt->execute($params);
			$rows_competition = $stmt->fetchAll( PDO::FETCH_ASSOC );

			$sql = "SELECT *
				FROM kp_competition_equipe
				WHERE Code_saison = ?
				AND Code_compet IN ($placeholders)";
			$stmt = $myBdd->pdo->prepare($sql);
			$params = array_merge(array($evt_saison), $arrayCompetitions);
			$stmt->execute($params);
			$rows_competition_equipe = $stmt->fetchAll( PDO::FETCH_ASSOC );
		}
		$export['kp_competition'] = $rows_competition;
		$export['kp_competition_equipe'] = $rows_competition_equipe;

		$arrayCompetitionsEquipes = [];
		foreach ($rows_competition_equipe as $row) {
			$arrayCompetitionsEquipes[] = $row['Id'];
		}

		$rows_competition_equipe_init = array();
		$rows_competition_equipe_joueur = array();
		$rows_competition_equipe_niveau = array();
		if (!empty($arrayCompetitionsEquipes)) {
			$placeholders = str_repeat('?,', count($arrayCompetitionsEquipes) - 1) . '?';

			$sql = "SELECT *
				FROM kp_competition_equipe_init
				WHERE Id IN ($placeholders)";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute($arrayCompetitionsEquipes);
			$rows_competition_equipe_init = $stmt->fetchAll( PDO::FETCH_ASSOC );

			$sql = "SELECT *
				FROM kp_competition_equipe_joueur
				WHERE Id_equipe IN ($placeholders)";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute($arrayCompetitionsEquipes);
			$rows_competition_equipe_joueur = $stmt->fetchAll( PDO::FETCH_ASSOC );

			$sql = "SELECT *
				FROM kp_competition_equipe_niveau
				WHERE Id IN ($placeholders)";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute($arrayCompetitionsEquipes);
			$rows_competition_equipe_niveau = $stmt->fetchAll( PDO::FETCH_ASSOC );
		}
		$export['kp_competition_equipe_init'] = $rows_competition_equipe_init;
		$export['kp_competition_equipe_joueur'] = $rows_competition_equipe_joueur;
		$export['kp_competition_equipe_niveau'] = $rows_competition_equipe_niveau;

		$rows_competition_equipe_journee = array();
		if (!empty($array_journees)) {
			$placeholders = str_repeat('?,', count($array_journees) - 1) . '?';
			$sql = "SELECT *
				FROM kp_competition_equipe_journee
				WHERE Id_journee IN ($placeholders)";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute($array_journees);
			$rows_competition_equipe_journee = $stmt->fetchAll( PDO::FETCH_ASSOC );
		}
		$export['kp_competition_equipe_journee'] = $rows_competition_equipe_journee;
		$export['kp_competition_equipe_niveau'] = $rows_competition_equipe_niveau;

		$rows_match = array();
		if (!empty($array_journees)) {
			$placeholders = str_repeat('?,', count($array_journees) - 1) . '?';
			$sql = "SELECT *
				FROM kp_match
				WHERE Id_journee IN ($placeholders)";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute($array_journees);
			$rows_match = $stmt->fetchAll( PDO::FETCH_ASSOC );
		}
		$export['kp_match'] = $rows_match;

		$arrayMatchs = [];
		foreach ($rows_match as $row) {
			$arrayMatchs[] = $row['Id'];
		}

		$rows_match_detail = array();
		$rows_match_joueur = array();
		$rows_chrono = array();
		if (!empty($arrayMatchs)) {
			$placeholders = str_repeat('?,', count($arrayMatchs) - 1) . '?';

			$sql = "SELECT *
				FROM kp_match_detail
				WHERE Id_match IN ($placeholders)";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute($arrayMatchs);
			$rows_match_detail = $stmt->fetchAll( PDO::FETCH_ASSOC );

			$sql = "SELECT *
				FROM kp_match_joueur
				WHERE Id_match IN ($placeholders)";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute($arrayMatchs);
			$rows_match_joueur = $stmt->fetchAll( PDO::FETCH_ASSOC );

			$sql = "SELECT *
				FROM kp_chrono
				WHERE IdMatch IN ($placeholders)";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute($arrayMatchs);
			$rows_chrono = $stmt->fetchAll( PDO::FETCH_ASSOC );
		}
		$export['kp_match_detail'] = $rows_match_detail;
		$export['kp_match_joueur'] = $rows_match_joueur;
		$export['kp_chrono'] = $rows_chrono;


		// exporter le résultat de la requête sql en json
		$json = json_encode($export);

		// générer un fichier à télécharger
		$filename = 'kp_evenement_' . $idEvenement . '.json';
		header('Content-type: application/json');
		header('Content-Disposition: attachment; filename=' . $filename);
		echo $json;
		exit;
	}

	function uploadLicenceZip()
	{
		//Variables
		$dossier = $_SERVER['DOCUMENT_ROOT'] . '/PCE/';
		$fichier = basename($_FILES['licencies']['name']);
		$taille_maxi = 2000000; //en octets
		$taille = filesize($_FILES['licencies']['tmp_name']);
		$extensions = array('.zip');
		$extension = strrchr($_FILES['licencies']['name'], '.');

		//Vérifications de sécurité...
		if (!in_array($extension, $extensions)) { //Si l'extension n'est pas dans le tableau
			$erreur = 'Erreur 1 !';
		}
		if ($taille > $taille_maxi) { // fichier trop gros
			$erreur = 'Erreur  2 !';
		}
		if (!isset($erreur)) { //S'il n'y a pas d'erreur, on upload
			if (move_uploaded_file($_FILES['licencies']['tmp_name'], $dossier . $fichier)) { //Si la fonction renvoie TRUE, c'est que ça a fonctionné...

				array_push($this->m_arrayinfo, 'Upload effectué avec succès !');
			} else { //Sinon (la fonction renvoie FALSE).
				die('Echec de l\'upload ! ' . $_FILES['licencies']['tmp_name']);
			}
		} else {
			die($erreur);
		}

		// FONCTION DEZIP
		$zip = new PclZip($dossier . $fichier);

		// contrôle du contenu de l'archive
		if (($list = $zip->listContent()) == 0) {
			unlink($dossier . $fichier); //On nettoie
			die("Error : " . $zip->errorInfo(true));
		}
		// contrôle du nombre de fichiers contenus
		if (sizeof($list) > 1) { // plusieurs fichiers dans l'archive !
			unlink($dossier . $fichier); //On nettoie
			die("Erreur 3 !");
		}
		// contrôle du nom de fichier
		$dezip_name = explode('.', $list[0]['filename']);
		if ($dezip_name[1] <> "pce") { // mauvaise extension
			unlink($dossier . $fichier); //On nettoie
			die("Erreur 4 !");
		}
		if (!preg_match("/^licences20/", $dezip_name[0])) { // mauvais nom de fichier
			unlink($dossier . $fichier); //On nettoie
			die("Erreur 5 !");
		}

		// dezip dans le même dossier
		if ($zip->extract(PCLZIP_OPT_PATH, $dossier) == 0) {
			unlink($dossier . $fichier); //On nettoie
			die("Error : " . $zip->errorInfo(true));
		} else {
			unlink($dossier . $fichier); //On nettoie (le fichier zip est devenu inutile)
			array_push($this->m_arrayinfo, 'Dezip effectué avec succès !');
		}

		rename($dossier . $list[0]['filename'], $dossier . "licences.pce"); // on renomme pour traitement suivant
		$myBdd = new MyBdd();
		$myBdd->ImportPCE2("licences.pce");

		$this->m_arrayinfo = array_merge($this->m_arrayinfo, $myBdd->m_arrayinfo);
	}

	function uploadCalendrierCsv()
	{
		//Variables
		$dossier = $_SERVER['DOCUMENT_ROOT'] . '/PCE/';
		$fichier = basename($_FILES['calendrier']['name']);
		$taille_maxi = 200000; //en octets
		$taille = filesize($_FILES['calendrier']['tmp_name']);
		$extensions = array('.csv');
		$extension = strrchr($_FILES['calendrier']['name'], '.');

		//Vérifications de sécurité...
		if (!in_array($extension, $extensions)) { //Si l'extension n'est pas dans le tableau
			$erreur = 'Erreur 1 !';
		}
		if ($taille > $taille_maxi) { // fichier trop gros
			$erreur = 'Erreur  2 !';
		}
		if (!isset($erreur)) { //S'il n'y a pas d'erreur, on upload
			if (move_uploaded_file($_FILES['calendrier']['tmp_name'], $dossier . $fichier)) { //Si la fonction renvoie TRUE, c'est que ça a fonctionné...
				array_push($this->m_arrayinfo, 'Upload effectué avec succès !');
				$myBdd = new MyBdd();
				$myBdd->ImportCalendrier("calendrier.csv");
				$this->m_arrayinfo = array_merge($this->m_arrayinfo, $myBdd->m_arrayinfo);
			} else { //Sinon (la fonction renvoie FALSE).
				die('Echec de l\'upload !' . $_FILES['calendrier']['tmp_name']);
			}
		} else {
			die($erreur);
		}
	}

	function renameImage()
	{
		// Get form parameters
		$renameType = utyGetPost('renameImageType', '');
		$currentName = utyGetPost('currentImageName', '');
		$newName = utyGetPost('newImageName', '');

		if (empty($renameType) || empty($currentName) || empty($newName)) {
			array_push($this->m_arrayinfo, 'Erreur : Tous les champs sont requis pour le renommage.');
			return;
		}

		// Define image type configurations
		$imageConfig = [
			'logo_competition' => [
				'destination' => $_SERVER['DOCUMENT_ROOT'] . '/img/logo/',
			],
			'bandeau_competition' => [
				'destination' => $_SERVER['DOCUMENT_ROOT'] . '/img/logo/',
			],
			'sponsor_competition' => [
				'destination' => $_SERVER['DOCUMENT_ROOT'] . '/img/logo/',
			],
			'logo_club' => [
				'destination' => $_SERVER['DOCUMENT_ROOT'] . '/img/KIP/logo/',
			],
			'logo_nation' => [
				'destination' => $_SERVER['DOCUMENT_ROOT'] . '/img/Nations/',
			],
		];

		// Validate image type
		if (!isset($imageConfig[$renameType])) {
			array_push($this->m_arrayinfo, 'Erreur : Type d\'image non valide.');
			return;
		}

		$config = $imageConfig[$renameType];
		$currentPath = $config['destination'] . $currentName;
		$newPath = $config['destination'] . $newName;

		// Check if current file exists
		if (!file_exists($currentPath)) {
			array_push($this->m_arrayinfo, 'Erreur : Le fichier "' . $currentName . '" n\'existe pas dans le dossier de destination.');
			return;
		}

		// Check if current and new names are the same
		if ($currentName === $newName) {
			array_push($this->m_arrayinfo, 'Erreur : Le nouveau nom doit être différent de l\'ancien.');
			return;
		}

		// Extract extensions
		$currentExtension = pathinfo($currentName, PATHINFO_EXTENSION);
		$newExtension = pathinfo($newName, PATHINFO_EXTENSION);

		// Validate that extension stays the same
		if (strtolower($currentExtension) !== strtolower($newExtension)) {
			array_push($this->m_arrayinfo, 'Erreur : L\'extension doit rester la même. Extension actuelle : .' . $currentExtension);
			return;
		}

		// Check if new filename already exists
		if (file_exists($newPath)) {
			array_push($this->m_arrayinfo, 'Erreur : Un fichier portant le nom "' . $newName . '" existe déjà dans le dossier de destination.');
			return;
		}

		// Rename the file
		if (rename($currentPath, $newPath)) {
			array_push($this->m_arrayinfo, 'Succès : Le fichier "' . $currentName . '" a été renommé en "' . $newName . '".');
		} else {
			array_push($this->m_arrayinfo, 'Erreur : Impossible de renommer le fichier.');
		}
	}

	function uploadImage()
	{
		// Get form parameters
		$imageType = utyGetPost('imageType', '');
		$imageFile = $_FILES['imageFile'] ?? null;

		if (!$imageFile || $imageFile['error'] !== UPLOAD_ERR_OK) {
			array_push($this->m_arrayinfo, 'Erreur : Aucun fichier sélectionné ou erreur lors de l\'upload.');
			return;
		}

		// Define image type configurations
		$imageConfig = [
			'logo_competition' => [
				'prefix' => 'L-',
				'extension' => '.jpg',
				'mime_types' => ['image/jpeg', 'image/jpg'],
				'max_width' => 1000,
				'max_height' => 1000,
				'destination' => $_SERVER['DOCUMENT_ROOT'] . '/img/logo/',
				'name_fields' => ['codeCompetition', 'saison'],
			],
			'bandeau_competition' => [
				'prefix' => 'B-',
				'extension' => '.jpg',
				'mime_types' => ['image/jpeg', 'image/jpg'],
				'max_width' => 2480,
				'max_height' => 250,
				'destination' => $_SERVER['DOCUMENT_ROOT'] . '/img/logo/',
				'name_fields' => ['codeCompetition', 'saison'],
			],
			'sponsor_competition' => [
				'prefix' => 'S-',
				'extension' => '.jpg',
				'mime_types' => ['image/jpeg', 'image/jpg'],
				'max_width' => 2480,
				'max_height' => 250,
				'destination' => $_SERVER['DOCUMENT_ROOT'] . '/img/logo/',
				'name_fields' => ['codeCompetition', 'saison'],
			],
			'logo_club' => [
				'prefix' => '',
				'extension' => '-logo.png',
				'mime_types' => ['image/png'],
				'max_width' => 200,
				'max_height' => 200,
				'destination' => $_SERVER['DOCUMENT_ROOT'] . '/img/KIP/logo/',
				'name_fields' => ['numeroClub'],
			],
			'logo_nation' => [
				'prefix' => '',
				'extension' => '.png',
				'mime_types' => ['image/png'],
				'max_width' => 200,
				'max_height' => 200,
				'destination' => $_SERVER['DOCUMENT_ROOT'] . '/img/Nations/',
				'name_fields' => ['codeNation'],
			],
		];

		// Validate image type
		if (!isset($imageConfig[$imageType])) {
			array_push($this->m_arrayinfo, 'Erreur : Type d\'image non valide.');
			return;
		}

		$config = $imageConfig[$imageType];

		// Validate MIME type
		$finfo = finfo_open(FILEINFO_MIME_TYPE);
		$mimeType = finfo_file($finfo, $imageFile['tmp_name']);

		if (!in_array($mimeType, $config['mime_types'])) {
			array_push($this->m_arrayinfo, 'Erreur : Type de fichier non autorisé. Attendu : ' . implode(', ', $config['mime_types']));
			return;
		}

		// Build filename from form fields
		$filenameParts = [];
		foreach ($config['name_fields'] as $field) {
			$value = utyGetPost($field, '');
			if (empty($value)) {
				array_push($this->m_arrayinfo, 'Erreur : Champ ' . $field . ' requis pour le nom du fichier.');
				return;
			}
			$filenameParts[] = $value;
		}

		$filename = $config['prefix'] . implode('-', $filenameParts) . $config['extension'];
		$destinationPath = $config['destination'] . $filename;

		// Check if destination directory exists, create if needed
		if (!is_dir($config['destination'])) {
			if (!mkdir($config['destination'], 0755, true)) {
				array_push($this->m_arrayinfo, 'Erreur : Impossible de créer le répertoire de destination.');
				return;
			}
		}

		// Check if file already exists
		if (file_exists($destinationPath)) {
			array_push($this->m_arrayinfo, 'ERREUR : Un fichier portant le nom "' . $filename . '" existe déjà dans le dossier de destination.');
			array_push($this->m_arrayinfo, 'Veuillez utiliser la fonctionnalité de renommage ci-dessous pour renommer le fichier existant avant de procéder à l\'upload.');

			// Store duplicate file info for pre-filling rename form
			$this->m_duplicate_file = array(
				'filename' => $filename,
				'type' => $imageType,
				'destination' => $config['destination']
			);
			return;
		}

		// Get image dimensions
		$imageInfo = getimagesize($imageFile['tmp_name']);
		if ($imageInfo === false) {
			array_push($this->m_arrayinfo, 'Erreur : Fichier image invalide.');
			return;
		}

		list($width, $height) = $imageInfo;

		// Check memory requirements before loading image (GD uses ~4-5 bytes per pixel)
		$estimatedMemory = $width * $height * 5;
		$memoryLimit = ini_get('memory_limit');
		$memoryLimitBytes = (int)$memoryLimit * 1024 * 1024; // Assumes 'M' suffix
		$currentUsage = memory_get_usage(true);
		if ($estimatedMemory * 2 > ($memoryLimitBytes - $currentUsage)) {
			array_push($this->m_arrayinfo, "Erreur : Image trop grande ({$width}x{$height} px). Veuillez réduire la taille de l'image avant de l'uploader.");
			return;
		}

		// Check if resizing is needed
		$needsResize = ($width > $config['max_width'] || $height > $config['max_height']);

		if ($needsResize) {
			// Calculate new dimensions maintaining aspect ratio
			$ratio = min($config['max_width'] / $width, $config['max_height'] / $height);
			$newWidth = (int)($width * $ratio);
			$newHeight = (int)($height * $ratio);

			// Create image resource from uploaded file based on actual MIME type
			if ($mimeType === 'image/png') {
				$sourceImage = imagecreatefrompng($imageFile['tmp_name']);
			} else {
				$sourceImage = imagecreatefromjpeg($imageFile['tmp_name']);
			}

			if ($sourceImage === false) {
				array_push($this->m_arrayinfo, 'Erreur : Impossible de traiter l\'image source.');
				return;
			}

			// Create new image with resized dimensions
			$resizedImage = imagecreatetruecolor($newWidth, $newHeight);

			// Preserve transparency for PNG
			if ($mimeType === 'image/png') {
				imagealphablending($resizedImage, false);
				imagesavealpha($resizedImage, true);
				$transparent = imagecolorallocatealpha($resizedImage, 0, 0, 0, 127);
				imagefill($resizedImage, 0, 0, $transparent);
			}

			// Resize the image
			imagecopyresampled($resizedImage, $sourceImage, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

			// Save resized image
			if ($mimeType === 'image/png') {
				$result = imagepng($resizedImage, $destinationPath, 9);
			} else {
				$result = imagejpeg($resizedImage, $destinationPath, 90);
			}

			// Free memory
			unset($sourceImage);
			unset($resizedImage);

			if ($result) {
				array_push($this->m_arrayinfo, "Image redimensionnée et uploadée avec succès : $filename");
				array_push($this->m_arrayinfo, "Dimensions originales : {$width}x{$height} → Nouvelles dimensions : {$newWidth}x{$newHeight}");
			} else {
				array_push($this->m_arrayinfo, 'Erreur : Impossible de sauvegarder l\'image redimensionnée.');
			}
		} else {
			// No resizing needed, just move the file
			if (move_uploaded_file($imageFile['tmp_name'], $destinationPath)) {
				array_push($this->m_arrayinfo, "Image uploadée avec succès : $filename");
				array_push($this->m_arrayinfo, "Dimensions : {$width}x{$height}");
			} else {
				array_push($this->m_arrayinfo, 'Erreur : Échec de l\'upload du fichier.');
			}
		}
	}

	/**
	 * Copie plusieurs compétitions d'une saison à une autre avec leurs journées
	 * - Les compétitions copiées sont non publiques, statut ATT
	 * - Les journées sont dupliquées avec dates ajustées (+1 an, même jour de semaine)
	 * - Pour les compétitions de type CP : si option cochée, les matchs sont copiés avec leurs encodages ; sinon, seule la première journée est copiée
	 * - Les équipes ne sont pas copiées
	 */
	function CopyCompetitions()
	{
		$saisonSource = utyGetPost('saisonSourceCompet', '');
		$saisonCible = utyGetPost('saisonCibleCompet', '');
		$arrayCodesCompet = utyGetPost('codesCompet', array());
		$copierMatchsCP = utyGetPost('copierMatchsCP', 'off') === 'on';

		if (strlen($saisonSource) == 0 || strlen($saisonCible) == 0) {
			array_push($this->m_arrayinfo, 'Veuillez sélectionner une saison source et une saison cible.');
			return;
		}

		if ($saisonSource == $saisonCible) {
			array_push($this->m_arrayinfo, 'Les saisons source et cible doivent être différentes.');
			return;
		}

		if (empty($arrayCodesCompet)) {
			array_push($this->m_arrayinfo, 'Veuillez sélectionner au moins une compétition à copier.');
			return;
		}

		$myBdd = $this->myBdd;

		// Calcul du décalage en années entre les saisons
		$yearOffset = (int)$saisonCible - (int)$saisonSource;

		try {
			$myBdd->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			$myBdd->pdo->beginTransaction();

			$nbCompetCopied = 0;
			$nbCompetSkipped = 0;
			$nbJourneesCopied = 0;
			$nbMatchsCopied = 0;

			foreach ($arrayCodesCompet as $codeCompet) {
				// Vérifier si la compétition existe déjà dans la saison cible
				$sqlCheck = "SELECT COUNT(*) as nb FROM kp_competition WHERE Code = ? AND Code_saison = ?";
				$stmtCheck = $myBdd->pdo->prepare($sqlCheck);
				$stmtCheck->execute(array($codeCompet, $saisonCible));
				$checkResult = $stmtCheck->fetch();

				if ($checkResult['nb'] > 0) {
					// Compétition existe déjà, on l'ignore
					array_push($this->m_arrayinfo, "⚠️ Compétition $codeCompet ignorée : existe déjà dans la saison $saisonCible");
					$nbCompetSkipped++;
					continue;
				}

				// Récupérer les données de la compétition source
				$sqlSource = "SELECT * FROM kp_competition WHERE Code = ? AND Code_saison = ?";
				$stmtSource = $myBdd->pdo->prepare($sqlSource);
				$stmtSource->execute(array($codeCompet, $saisonSource));
				$compet = $stmtSource->fetch(PDO::FETCH_ASSOC);

				if (!$compet) {
					array_push($this->m_arrayinfo, "⚠️ Compétition $codeCompet non trouvée dans la saison $saisonSource");
					continue;
				}

				// Détecter si c'est une compétition de type CP (phases)
				$isTypeCP = ($compet['Code_typeclt'] == 'CP');

				// Insérer la nouvelle compétition avec les modifications demandées
				// Inclure les champs pour les compétitions MULTI : points_grid, multi_competitions, ranking_structure_type
				$sqlInsertCompet = "INSERT INTO kp_competition (
					Code, Code_saison, Code_niveau, Libelle, Soustitre, Soustitre2,
					Web, BandeauLink, LogoLink, SponsorLink, En_actif, Titre_actif,
					Bandeau_actif, Logo_actif, Sponsor_actif, Kpi_ffck_actif,
					ToutGroup, TouteSaisons, Code_ref, GroupOrder, Code_typeclt,
					points_grid, multi_competitions, ranking_structure_type, goalaverage,
					Age_min, Age_max, Sexe, Code_tour, Nb_equipes, Verrou, Statut,
					Qualifies, Elimines, Points, Date_calcul, Mode_calcul,
					Date_publication, Date_publication_calcul, Mode_publication_calcul,
					Code_uti_calcul, Code_uti_publication, Publication, Date_publi,
					Code_uti_publi, commentairesCompet
				) VALUES (
					?, ?, ?, ?, ?, ?,
					?, ?, ?, ?, ?, ?,
					?, ?, ?, ?,
					?, ?, ?, ?, ?,
					?, ?, ?, ?,
					?, ?, ?, ?, ?, ?, ?,
					?, ?, ?, ?, ?,
					?, ?, ?,
					?, ?, ?, ?,
					?, ?
				)";

				$stmtInsertCompet = $myBdd->pdo->prepare($sqlInsertCompet);
				$stmtInsertCompet->execute(array(
					$compet['Code'],
					$saisonCible,
					$compet['Code_niveau'],
					$compet['Libelle'],
					$compet['Soustitre'],
					$compet['Soustitre2'],
					$compet['Web'],
					$compet['BandeauLink'],
					$compet['LogoLink'],
					$compet['SponsorLink'],
					$compet['En_actif'],
					$compet['Titre_actif'], // Conserver Titre_actif
					$compet['Bandeau_actif'],
					$compet['Logo_actif'],
					$compet['Sponsor_actif'],
					$compet['Kpi_ffck_actif'],
					$compet['ToutGroup'],
					$compet['TouteSaisons'],
					$compet['Code_ref'],
					$compet['GroupOrder'],
					$compet['Code_typeclt'],
					$compet['points_grid'] ?? null, // Grille de points pour MULTI
					$compet['multi_competitions'] ?? null, // Compétitions sources pour MULTI (JSON)
					$compet['ranking_structure_type'] ?? 'team', // Type de classement pour MULTI
					$compet['goalaverage'] ?? 'gen', // Type de goal-average (gen / part)
					$compet['Age_min'],
					$compet['Age_max'],
					$compet['Sexe'],
					$compet['Code_tour'],
					0, // Nb_equipes = 0
					'N', // Verrou = 'N'
					'ATT', // Statut = 'ATT'
					$compet['Qualifies'],
					$compet['Elimines'],
					$compet['Points'],
					'0000-00-00 00:00:00',
					$compet['Mode_calcul'],
					'0000-00-00 00:00:00',
					'0000-00-00 00:00:00',
					$compet['Mode_publication_calcul'],
					'',
					'',
					'', // Publication = '' (non publique)
					'0000-00-00 00:00:00',
					'',
					'' // commentairesCompet vidé
				));

				$nbCompetCopied++;

				// Copier les journées de cette compétition
				$sqlJournees = "SELECT * FROM kp_journee WHERE Code_competition = ? AND Code_saison = ?";
				$stmtJournees = $myBdd->pdo->prepare($sqlJournees);
				$stmtJournees->execute(array($codeCompet, $saisonSource));
				$journees = $stmtJournees->fetchAll(PDO::FETCH_ASSOC);


				// Si compétition CP et copierMatchsCP = false, ne copier que la première journée
				if ($isTypeCP && !$copierMatchsCP && count($journees) > 0) {
					$journees = array(reset($journees)); // Ne garder que la première journée
				}
				foreach ($journees as $journee) {
					$oldIdJournee = $journee['Id'];

					// Calculer les nouvelles dates (même jour de semaine, année suivante)
					$newDateDebut = $this->adjustDateSameWeekday($journee['Date_debut'], $yearOffset);
					$newDateFin = $this->adjustDateSameWeekday($journee['Date_fin'], $yearOffset);

					// Générer un nouvel ID pour la journée
					$newIdJournee = $myBdd->GetNextIdJournee();

					$sqlInsertJournee = "INSERT INTO kp_journee (
						Id, Code_competition, Code_saison, Date_debut, Date_fin,
						Nom, Libelle, Lieu, Departement, Plan_eau,
						Responsable_insc, Responsable_insc_adr, Responsable_insc_cp, Responsable_insc_ville,
						Responsable_R1, Etat, Type, Code_organisateur, Organisateur,
						Organisateur_adr, Organisateur_cp, Organisateur_ville,
						Delegue, ChefArbitre, Validation, Code_uti, Phase, Niveau, Etape,
						Nbequipes, Publication, Id_dupli, Public_prin, Public_sec
					) VALUES (
						?, ?, ?, ?, ?,
						?, ?, ?, ?, ?,
						?, ?, ?, ?,
						?, ?, ?, ?, ?,
						?, ?, ?,
						?, ?, ?, ?, ?, ?, ?,
						?, ?, ?, ?, ?
					)";

					$stmtInsertJournee = $myBdd->pdo->prepare($sqlInsertJournee);
					$stmtInsertJournee->execute(array(
						$newIdJournee,
						$codeCompet,
						$saisonCible,
						$newDateDebut,
						$newDateFin,
						$journee['Nom'], // Nom : copier
						$journee['Libelle'], // Libelle : copier
						'', // Lieu : vide
						'', // Departement : vide
						'', // Plan_eau : vide
						'', // Responsable_insc : vide
						'', // Responsable_insc_adr : vide
						'', // Responsable_insc_cp : vide
						'', // Responsable_insc_ville : vide
						'', // Responsable_R1 : vide
						$journee['Etat'],
						$journee['Type'],
						'', // Code_organisateur : vide
						'', // Organisateur : vide
						'', // Organisateur_adr : vide
						'', // Organisateur_cp : vide
						'', // Organisateur_ville : vide
						'', // Delegue : vide
						'', // ChefArbitre : vide
						'N', // Validation = 'N'
						'',
						$journee['Phase'], // Phase : copier
						$journee['Niveau'], // Niveau : copier
						$journee['Etape'], // Etape : copier
						$journee['Nbequipes'],
						'', // Publication = '' (non publiée)
						null, // Id_dupli = NULL
						'O',
						'O'
					));

					$nbJourneesCopied++;

					// Pour les compétitions de type CP, copier les matchs avec leurs encodages
					if ($isTypeCP && $copierMatchsCP) {
						$sqlMatchs = "SELECT * FROM kp_match WHERE Id_journee = ?";
						$stmtMatchs = $myBdd->pdo->prepare($sqlMatchs);
						$stmtMatchs->execute(array($oldIdJournee));

						while ($match = $stmtMatchs->fetch(PDO::FETCH_ASSOC)) {
							// Ajuster la date du match
							$newDateMatch = $this->adjustDateSameWeekday($match['Date_match'], $yearOffset);

							$sqlInsertMatch = "INSERT INTO kp_match (
								Id_journee, Libelle, Type, Statut, Date_match, Heure_match, Heure_fin,
								Terrain, Numero_ordre, Periode,
								Id_equipeA, Id_equipeB, ColorA, ColorB,
								ScoreA, ScoreB, ScoreDetailA, ScoreDetailB, CoeffA, CoeffB,
								Commentaires_officiels, Commentaires,
								Arbitre_principal, Arbitre_secondaire,
								Matric_arbitre_principal, Matric_arbitre_secondaire,
								Secretaire, Chronometre, Timeshoot, Ligne1, Ligne2,
								Publication, Code_uti, Validation
							) VALUES (
								?, ?, ?, ?, ?, ?, ?,
								?, ?, ?,
								?, ?, ?, ?,
								?, ?, ?, ?, ?, ?,
								?, ?,
								?, ?,
								?, ?,
								?, ?, ?, ?, ?,
								?, ?, ?
							)";

							$stmtInsertMatch = $myBdd->pdo->prepare($sqlInsertMatch);
							$stmtInsertMatch->execute(array(
								$newIdJournee, // Nouvelle journée
								$match['Libelle'], // Libelle : conserver (encodage)
								$match['Type'], // Type : conserver
								'ATT', // Statut = 'ATT' (non validé)
								$newDateMatch, // Date_match : ajustée
								$match['Heure_match'], // Heure_match : conserver
								'00:00:00', // Heure_fin : vide
								$match['Terrain'], // Terrain : conserver
								$match['Numero_ordre'], // Numero_ordre : conserver
								$match['Periode'], // Periode : conserver
								null, // Id_equipeA : vide
								null, // Id_equipeB : vide
								null, // ColorA : vide
								null, // ColorB : vide
								null, // ScoreA : vide
								null, // ScoreB : vide
								null, // ScoreDetailA : vide
								null, // ScoreDetailB : vide
								1, // CoeffA : défaut
								1, // CoeffB : défaut
								null, // Commentaires_officiels : vide
								null, // Commentaires : vide
								null, // Arbitre_principal : vide
								null, // Arbitre_secondaire : vide
								null, // Matric_arbitre_principal : vide
								null, // Matric_arbitre_secondaire : vide
								null, // Secretaire : vide
								null, // Chronometre : vide
								null, // Timeshoot : vide
								null, // Ligne1 : vide
								null, // Ligne2 : vide
								'', // Publication = '' (non publié)
								'', // Code_uti : vide
								'' // Validation = '' (non validé)
							));

							$nbMatchsCopied++;
						}
					}
				}

				$competInfo = "✓ Compétition $codeCompet copiée vers la saison $saisonCible";
				if ($isTypeCP && $nbMatchsCopied > 0) {
					$competInfo .= " (avec matchs)";
				}
				array_push($this->m_arrayinfo, $competInfo);
			}

			$myBdd->pdo->commit();

			$message = "Copie terminée : $nbCompetCopied compétition(s) copiée(s), $nbJourneesCopied journée(s) créée(s)";
			if ($nbMatchsCopied > 0) {
				$message .= ", $nbMatchsCopied match(s) créé(s)";
			}
			$message .= ".";
			if ($nbCompetSkipped > 0) {
				$message .= " ($nbCompetSkipped ignorée(s) car déjà existante(s))";
			}
			array_push($this->m_arrayinfo, $message);

			$myBdd->utyJournal('Copie Compétitions', $saisonSource, '', null, null, null,
				"Vers saison $saisonCible : $nbCompetCopied copiées, $nbJourneesCopied journées, $nbMatchsCopied matchs, $nbCompetSkipped ignorées");

		} catch (Exception $e) {
			$myBdd->pdo->rollBack();
			utySendMail("[KPI] Erreur SQL", "Copie Compétitions, $saisonSource => $saisonCible" . '\r\n' . $e->getMessage());
			array_push($this->m_arrayinfo, "Erreur lors de la copie des compétitions : " . $e->getMessage());
		}
	}

	/**
	 * Ajuste une date pour garder le même jour de la semaine après un décalage en années
	 * Ex: samedi 5 avril 2025 avec +1 an -> samedi 4 avril 2026
	 *
	 * @param string $dateStr Date au format Y-m-d
	 * @param int $yearOffset Nombre d'années à ajouter
	 * @return string Date ajustée au format Y-m-d
	 */
	private function adjustDateSameWeekday($dateStr, $yearOffset)
	{
		if (empty($dateStr) || $dateStr == '0000-00-00') {
			return $dateStr;
		}

		$date = new DateTime($dateStr);
		$originalDayOfWeek = (int)$date->format('N'); // 1 (lundi) à 7 (dimanche)

		// Ajouter les années
		$date->modify("+$yearOffset years");

		// Obtenir le jour de la semaine de la nouvelle date
		$newDayOfWeek = (int)$date->format('N');

		// Calculer la différence de jours pour retrouver le même jour de la semaine
		$dayDiff = $originalDayOfWeek - $newDayOfWeek;

		// Ajuster pour que la différence soit minimale (-3 à +3 jours)
		if ($dayDiff > 3) {
			$dayDiff -= 7;
		} elseif ($dayDiff < -3) {
			$dayDiff += 7;
		}

		$date->modify("$dayDiff days");

		return $date->format('Y-m-d');
	}

	function CopyRc()
	{
		$saisonSource = utyGetPost('saisonSourceRc', '');
		$saisonCible = utyGetPost('saisonCibleRc', '');

		if (strlen($saisonSource) == 0 || strlen($saisonCible) == 0) {
			return 'Veuillez sélectionner une saison source et une saison cible.';
		}

		if ($saisonSource == $saisonCible) {
			return 'Les saisons source et cible doivent être différentes.';
		}

		$myBdd = $this->myBdd;

		// Vérifier que la saison source existe et a des RC
		$sql = "SELECT COUNT(*) as nb FROM kp_rc WHERE Code_saison = ?";
		$stmt = $myBdd->pdo->prepare($sql);
		$stmt->execute(array($saisonSource));
		$row = $stmt->fetch();

		if ($row['nb'] == 0) {
			array_push($this->m_arrayinfo, "Aucun RC trouvé pour la saison source $saisonSource.");
			return;
		}

		try {
			$myBdd->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
			$myBdd->pdo->beginTransaction();

			// Récupérer tous les RC de la saison source
			$sql = "SELECT Code_competition, Matric, Ordre
				FROM kp_rc
				WHERE Code_saison = ?
				ORDER BY Code_competition, Ordre";
			$stmt = $myBdd->pdo->prepare($sql);
			$stmt->execute(array($saisonSource));
			$arrayRc = $stmt->fetchAll();

			$nbCopied = 0;
			$nbSkipped = 0;

			// Copier chaque RC vers la saison cible
			$sqlInsert = "INSERT INTO kp_rc (Code_saison, Code_competition, Matric, Ordre)
				VALUES (?, ?, ?, ?)";
			$stmtInsert = $myBdd->pdo->prepare($sqlInsert);

			// Vérifier si le RC existe déjà pour éviter les doublons
			$sqlCheck = "SELECT COUNT(*) as nb FROM kp_rc
				WHERE Code_saison = ? AND Code_competition = ? AND Matric = ?";
			$stmtCheck = $myBdd->pdo->prepare($sqlCheck);

			foreach ($arrayRc as $rc) {
				// Vérifier si ce RC existe déjà dans la saison cible
				$stmtCheck->execute(array(
					$saisonCible,
					$rc['Code_competition'],
					$rc['Matric']
				));
				$check = $stmtCheck->fetch();

				if ($check['nb'] == 0) {
					// Insérer le RC dans la saison cible
					$stmtInsert->execute(array(
						$saisonCible,
						$rc['Code_competition'],
						$rc['Matric'],
						$rc['Ordre']
					));
					$nbCopied++;
				} else {
					$nbSkipped++;
				}
			}

			$myBdd->pdo->commit();

			$message = "Copie des RC terminée : $nbCopied RC copiés de la saison $saisonSource vers $saisonCible.";
			if ($nbSkipped > 0) {
				$message .= " ($nbSkipped RC ignorés car déjà existants)";
			}

			$myBdd->utyJournal('Copie RC', $saisonSource, '', null, null, null, "Vers saison $saisonCible : $nbCopied copiés, $nbSkipped ignorés");

			array_push($this->m_arrayinfo, $message);
			return;

		} catch (Exception $e) {
			$myBdd->pdo->rollBack();
			utySendMail("[KPI] Erreur SQL", "Copie RC, $saisonSource => $saisonCible" . '\r\n' . $e->getMessage());

			array_push($this->m_arrayinfo, "Erreur lors de la copie des RC : " . $e->getMessage());
			return;
		}
	}

	function __construct()
	{
		parent::__construct(1);

		$this->myBdd = new MyBdd();
		$myBdd = $this->myBdd;

		$alertMessage = '';
		$arrayinfo = array();

		$jsondata = '';
		if (utyGetPost('json_data', false))
			$jsondata = stripcslashes($_POST['json_data']);

		$Cmd = utyGetPost('Cmd');
		$ParamCmd = utyGetPost('ParamCmd');

		if (strlen($Cmd) > 0) {
			if ($Cmd == 'ExportEvt') {
				($_SESSION['Profile'] <= 1) ? $alertMessage = $this->ExportEvt($ParamCmd) : $alertMessage = 'Vous n avez pas les droits pour cette action.';
			}

			if ($Cmd == 'ActiveSaison') ($_SESSION['Profile'] <= 2) ? $this->SetActiveSaison() : $alertMessage = 'Vous n avez pas les droits pour cette action.';

			if ($Cmd == 'AddSaison') ($_SESSION['Profile'] <= 2) ? $this->AddSaison() : $alertMessage = 'Vous n avez pas les droits pour cette action.';

			if ($Cmd == 'FusionJoueurs') ($_SESSION['Profile'] == 1) ? $alertMessage = $this->FusionJoueurs() : $alertMessage = 'Vous n avez pas les droits pour cette action.';

			if ($Cmd == 'FusionAutomatiqueLicenciesNonFederaux') ($_SESSION['Profile'] == 1) ? $alertMessage = $this->FusionAutomatiqueLicenciesNonFederaux() : $alertMessage = 'Vous n avez pas les droits pour cette action.';

			if ($Cmd == 'RenomEquipe') ($_SESSION['Profile'] == 1) ? $alertMessage = $this->RenomEquipe() : $alertMessage = 'Vous n avez pas les droits pour cette action.';

			if ($Cmd == 'FusionEquipes') ($_SESSION['Profile'] == 1) ? $alertMessage = $this->FusionEquipes() : $alertMessage = 'Vous n avez pas les droits pour cette action.';

			if ($Cmd == 'DeplaceEquipe') ($_SESSION['Profile'] == 1) ? $alertMessage = $this->DeplaceEquipe() : $alertMessage = 'Vous n avez pas les droits pour cette action.';

			if ($Cmd == 'ChangeCode') ($_SESSION['Profile'] == 1) ? $alertMessage = $this->ChangeCode() : $alertMessage = 'Vous n avez pas les droits pour cette action.';

			if ($Cmd == 'ChangeAuthSaison') ($_SESSION['Profile'] <= 2) ? $this->ChangeAuthSaison() : $alertMessage = 'Vous n avez pas les droits pour cette action.';

			if ($Cmd == 'PurgeCache') {
				if ($_SESSION['Profile'] <= 1) {
					$this->PurgeCacheFiles();
					// Les messages seront affichés via $arrayinfo dans le switch ci-dessous
				} else {
					$alertMessage = 'Vous n avez pas les droits pour cette action.';
				}
			}

			if ($Cmd == 'CopyRc') ($_SESSION['Profile'] <= 2) ? $alertMessage = $this->CopyRc() : $alertMessage = 'Vous n avez pas les droits pour cette action.';

			if ($Cmd == 'CopyCompetitions') {
				if ($_SESSION['Profile'] == 1) {
					$this->CopyCompetitions();
					// Les messages seront affichés via $arrayinfo dans le switch ci-dessous
				} else {
					$alertMessage = 'Vous n avez pas les droits pour cette action.';
				}
			}

			// Pour PurgeCache, CopyCompetitions et FusionAutomatique, on ne redirige pas car on affiche les résultats via $arrayinfo
			if ($alertMessage == '' && $Cmd != 'PurgeCache' && $Cmd != 'FusionAutomatiqueLicenciesNonFederaux' && $Cmd != 'CopyCompetitions') {
				header("Location: " . utyGetScheme() . "://" . $_SERVER['HTTP_HOST'] . $_SERVER['PHP_SELF']);
				exit;
			}
		}

		switch (true) {
			case isset($_POST['importPCE']):
				$myBdd->ImportPCE2("licences.pce");
				$arrayinfo = $myBdd->m_arrayinfo;
				break;
			case isset($_POST['Control']) && $_POST['Control'] == 'importPCE2':
				$myBdd->ImportPCE2();
				$arrayinfo = $myBdd->m_arrayinfo;
				break;
			case isset($_POST['importCalendrier']) && $_SESSION['Profile'] <= 2:
				$myBdd->ImportCalendrier("calendrier.csv");
				$arrayinfo = $myBdd->m_arrayinfo;
				break;
			case isset($_POST['uploadLicenceZip']):
				$this->m_arrayinfo = array();
				array_push($this->m_arrayinfo, 'Upload du fichier ...');
				$this->uploadLicenceZip();
				$arrayinfo = $this->m_arrayinfo;
				break;
			case isset($_POST['uploadCalendrierCsv']):
				$this->m_arrayinfo = array();
				array_push($this->m_arrayinfo, 'Upload du fichier ...');
				$this->uploadCalendrierCsv();
				$arrayinfo = $this->m_arrayinfo;
				break;
			case isset($_POST['uploadImage']):
				$this->m_arrayinfo = array();
				array_push($this->m_arrayinfo, 'Upload de l\'image en cours...');
				$this->uploadImage();
				$arrayinfo = $this->m_arrayinfo;
				break;
			case isset($_POST['renameImage']):
				$this->m_arrayinfo = array();
				array_push($this->m_arrayinfo, 'Renommage de l\'image en cours...');
				$this->renameImage();
				$arrayinfo = $this->m_arrayinfo;
				break;
			case $Cmd == 'PurgeCache':
			case $Cmd == 'FusionAutomatiqueLicenciesNonFederaux':
			case $Cmd == 'CopyCompetitions':
				$arrayinfo = $this->m_arrayinfo;
				break;
		}

		$msg = '';
		if (strlen($jsondata) > 0) {
			$jsondata = str_replace("\\\"", "\"", $jsondata);
			if (strstr($_SERVER['DOCUMENT_ROOT'], 'wamp') == false)
				$msg .= "*** IMPORT VERS KPI SERVEUR POLOWEB4 *** <br>";
			else
				$msg .= "*** EXPORT VERS MODE LOCAL **** <br>";
			$msg .= Replace_Evenement($jsondata);
		}

		if (PRODUCTION)
			$production = 'P';
		else
			$production = 'W';

		$this->SetTemplate("Operations", "Operations", false);
		$this->Load();
		$this->m_tpl->assign('AlertMessage', $alertMessage);
		$this->m_tpl->assign('arrayinfo', $arrayinfo);
		$this->m_tpl->assign('msg_json', $msg);
		$this->m_tpl->assign('production', $production);
		$this->m_tpl->assign('duplicate_file', $this->m_duplicate_file);
		$this->DisplayTemplate('GestionOperations');


	}

}

$page = new GestionOperations();
