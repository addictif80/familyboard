# RGPD : registre des traitements et analyse d'impact (AIPD) — base technique

> **Statut.** Document de travail établi à partir du code du dépôt (état du `docs/ROADMAP.md`). Il décrit ce que l'application **fait
> réellement**, pas ce qu'elle devrait faire. Il ne remplace pas l'avis d'un juriste ou d'un délégué à la protection des données :
> les champs marqués **[à compléter]** relèvent de décisions de l'exploitant (qualité de responsable de traitement, bases légales
> retenues, contrats), que le code ne peut pas établir. Chaque affirmation technique renvoie au fichier qui la porte.

## 1. Qui est responsable de quoi

| Rôle | Qui | Remarque |
|---|---|---|
| Responsable de traitement (données des familles) | **[à compléter]** : l'exploitant du service ou chaque famille ? | Pour une offre SaaS grand public, l'exploitant est en général responsable pour les comptes, la facturation et la sécurité ; les familles décident du contenu saisi. À trancher et à écrire dans les CGU / la politique de confidentialité. |
| Contact protection des données | **[à compléter]** | Une demande d'exercice de droits est suivie dans `/admin` (`gdpr_requests`, échéance de réponse et alerte `AdminAlerts`). |
| Sous-traitants | voir § 4 | Contrats de sous-traitance (art. 28) **[à compléter]**. |

## 2. Registre des traitements (art. 30)

| # | Traitement | Finalité | Données | Personnes | Base légale proposée | Conservation constatée dans le code |
|---|---|---|---|---|---|---|
| T1 | Comptes et authentification | accès au service | nom, e-mail, mot de passe (haché), rôle, 2FA (secret TOTP chiffré), sessions, appareils | membres, co-parents | contrat | tant que le compte existe ; sessions révoquées purgées après 90 jours, événements de sécurité 12 mois (`UserSessions::purgeOld`) |
| T2 | Organisation familiale | calendrier, tâches, courses, repas, mur, chat, albums, projets | contenu saisi, photos, avatars | membres, enfants | contrat | jusqu'à suppression par la famille ou du compte |
| T3 | Coparentalité et garde alternée | planning de garde, journal parental, échanges, frais, litiges | événements, messages, justificatifs, journal d'activité | parents, enfants | contrat ; intérêt légitime pour le journal | jusqu'à suppression ; à la suppression d'un co-parent, le contenu est **détaché** (nom conservé), pas supprimé (`AccountDeletion::deleteUser`) |
| T4 | Santé des enfants et des adultes | carnet de santé, traitements, allergies, fiche d'urgence, partage temporaire à un tiers | vaccinations, allergies, traitements, antécédents (`health_entries`), fiche d'urgence | enfants (mineurs), adultes | **consentement explicite** (art. 9) **[à valider]** | jusqu'à suppression ; liens de partage à expiration obligatoire (`HealthShareLink`) ; accès à la fiche d'urgence journalisé (`emergency_card_access_log`) |
| T5 | Position | check-in de localisation, minuteurs | latitude, longitude, horodatage | membres | **consentement** (interrupteur daté dans `user_consent_log`) | check-in expiré purgé chaque nuit ; position effacée dès que le suivi est coupé (`PrivacyController::updateConsents`) |
| T6 | Documents et coffre-fort | classement, garanties, courriers, mots de passe | fichiers, métadonnées, secrets du coffre | membres | contrat | jusqu'à suppression ; copies sur disque ou Nextcloud selon la configuration |
| T7 | Finances familiales | budget, dépenses, récurrents | montants, libellés | membres | contrat | jusqu'à suppression |
| T8 | Facturation | abonnement, paiement | identifiant client Stripe, statut, historique d'événements | titulaires | contrat, obligation légale (comptable) | événements Stripe : 60 jours (`StripeEventLog`) ; pièces comptables : **[à compléter]** (durée légale) |
| T9 | Messagerie par famille | boîte partagée, courrier scanné | e-mails, pièces jointes | familles, expéditeurs | contrat | messages scannés : 48 h (`MailScanMessage::RETENTION_HOURS`) ; reste : **[à compléter]** |
| T10 | Notifications | push, e-mail | abonnement push (point d'accès du navigateur), adresse e-mail, journal d'envoi (`email_logs`) | membres | contrat ; consentement pour le push | abonnements : jusqu'au désabonnement ; journal d'e-mails : **[à compléter]** |
| T11 | Assistant IA | aide à la saisie et à la recherche | requêtes et contexte transmis au modèle | membres | contrat | voir § 4 et AIPD § 5 |
| T12 | Sécurité et exploitation | journaux d'audit, activité, erreurs | adresse IP, agent, actions | membres, administrateurs | intérêt légitime | audit admin et activité : 24 mois ; tâches planifiées : 30 jours ; opérations admin : 12 mois |
| T13 | Support | tickets | message, e-mail, contexte | titulaires | contrat | tickets clos : 18 mois (`SupportTicket::purgeClosedOlderThan`) |
| T14 | Lettre d'information et témoignages | communication | e-mail, nom, texte | volontaires | consentement (daté) ; témoignage modéré avant publication | jusqu'au retrait du consentement |

## 3. Droits des personnes : ce qui existe réellement

| Droit | Mécanisme constaté | Limite |
|---|---|---|
| Accès et portabilité | export ZIP (JSON + fichiers) de ses données ou de la famille entière (`PrivacyController::exportData`, `DataExport`) | l'export famille est réservé à l'administrateur de la famille |
| Effacement | suppression de compte ; suppression de la famille ; transfert du rôle d'administrateur (`AccountDeletion`) | **le contenu créé par un membre qui part n'est pas supprimé** : il est détaché du compte, le nom reste en clair, une purge définitive se fait sur demande à l'administrateur système (`purgeDeletedUserData`). C'est une décision de conception (continuité de la famille) à **justifier** dans la politique de confidentialité et à expliquer à l'utilisateur au moment de la suppression. |
| Rectification | modification des données dans chaque module | — |
| Retrait du consentement | interrupteurs « position » et « lettre d'information » datés | pas d'interrupteur pour la santé : le consentement art. 9 est implicite dans l'activation du module **[à corriger si le choix est « consentement explicite »]** |
| Traçabilité des demandes | `gdpr_requests` dans `/admin`, échéance, alerte | traitement manuel |
| Copie des données d'un ancien titulaire | rapport conservé après suppression (`DeletedAccountController`) | durée de conservation du rapport : **[à compléter]** |

## 4. Destinataires et transferts constatés dans le code

| Service | Données envoyées | Déclenchement | Hors UE ? |
|---|---|---|---|
| **Stripe** | e-mail, identifiant famille, informations de paiement saisies chez Stripe | abonnement | possible (filiale US) : clauses contractuelles / certification **[à vérifier]** |
| **Services push des navigateurs** (Google, Apple, Mozilla) | contenu des notifications chiffré (aes128gcm) | notification push | oui pour certains ; contenu chiffré de bout en bout vers le navigateur |
| **Serveur SMTP** configuré | adresse et contenu des e-mails | e-mails transactionnels | selon l'hébergeur retenu |
| **Ollama** (défaut) | requête et contexte de l'assistant | assistant IA | **non : auto-hébergé**, aucune donnée ne quitte l'infrastructure (`AiProvider`) |
| **1min.ai** (option) | requête et contexte de l'assistant | assistant IA si l'administrateur choisit ce fournisseur | **à vérifier** : service externe ; à ne pas activer avec des données de santé ou d'enfants sans analyse |
| **Tavily** (option) | texte de recherche de recettes, adresses de pages | assistant IA (recettes) si une clé est configurée | **à vérifier** (service externe) |
| **Nextcloud** (option) | fichiers de la famille | stockage externe | selon l'hébergeur |
| **API publiques françaises** (`api-adresse.data.gouv.fr`, `data.education.gouv.fr`, `recherche-entreprises.api.gouv.fr`, `vigilance.meteofrance.fr`) | nom de commune, numéro SIREN, zone scolaire | alertes, vacances scolaires, fiche entreprise | non |
| **`leblogateur.fr`** | aucune donnée de famille (lecture d'un flux d'alertes) | à chaque passage du cron | — |
| **Polices et bibliothèques** | **aucune** depuis le lot « polices locales » : plus de Google Fonts, Chart.js et ZXing hébergés | — | — |

Un lien de **prévisualisation d'URL** et les **sources CalDAV** font aussi des requêtes sortantes vers des adresses fournies par l'utilisateur :
risque de requête vers le réseau interne : les deux résolvent le nom de domaine, refusent les adresses privées et réservées (`safePublicIp` dans `LinkPreview` et `CalDAVSource`) et fixent l'adresse obtenue ; la validation d'URL de `Validate` n'autorise que `http`, `https`, `webcal`. À revérifier à chaque évolution.

## 5. Analyse d'impact (AIPD) : traitements à risque élevé

Critères du G29/CEPD réunis : **données sensibles** (santé), **personnes vulnérables** (mineurs), **suivi systématique** (position), croisement
de données de plusieurs foyers (coparentalité). Une AIPD est donc **recommandée avant la commercialisation** des modules concernés.

### 5.1 Description

Modules concernés : santé (T4), position (T5), coparentalité (T3), assistant IA (T11). Ces données sont stockées dans la base MariaDB de
l'exploitant, accessibles par les membres de la famille selon leur rôle, et par l'administrateur système pour le support.

### 5.2 Nécessité et proportionnalité

| Point | Constat | Appréciation |
|---|---|---|
| Minimisation de la position | pas d'historique : purge des check-ins expirés, effacement à la coupure | **bonne pratique** |
| Santé | champs libres (`title`, `description`) : l'utilisateur peut y mettre n'importe quoi | à encadrer (aide à la saisie, mention « n'y mettez que le nécessaire ») |
| Durée de conservation de la santé et du journal parental | pas de purge automatique | **[à décider]** (par exemple à la majorité de l'enfant, ou après X ans d'inactivité de la famille) |
| Information et consentement | consentements datés uniquement pour la position et la lettre d'information (`user_consent_log`) ; je n'ai pas trouvé de consentement daté pour la santé | **à ajouter** (à confirmer par un parcours complet dans l'interface) |

### 5.3 Risques et mesures existantes

| Risque | Mesure constatée | Niveau résiduel |
|---|---|---|
| Accès d'un foyer aux données de l'autre foyer | cloisonnement par `family_id` et par planning de garde ; `tests/IsolationTest.php` (456 URL × 3 profils sans fuite, 625 écritures refusées) ; `CoparentScopingTest` | faible, **tant que le test tourne en CI** |
| Vol de session / requête forgée | cookies `SameSite`, garde `CrossSiteGuard`, jeton CSRF sur les formulaires, déconnexion en POST | faible |
| Compromission du serveur ou de la base | secrets applicatifs (2FA, SMTP, clés) chiffrés avec `APP_ENCRYPTION_KEY` ; **données de santé, messages et journal parental non chiffrés au niveau applicatif** | **moyen : à traiter** (voir § 6) |
| Perte de données | sauvegardes chiffrées et exercice de restauration (`docs/SAUVEGARDE.md`) | faible une fois la sauvegarde en place **[à vérifier en production]** |
| Fuite par un tiers (IA externe) | Ollama auto-hébergé par défaut | faible avec Ollama ; **élevé avec un service externe** |
| Fichiers servis sans contrôle d'accès | anciens fichiers de `public/uploads/` (noms aléatoires, sans authentification) | moyen jusqu'à l'exécution de `docs/MIGRATION_UPLOADS.md` |
| Partage de santé à un tiers (nounou, médecin) | lien à jeton, expiration obligatoire, accès journalisé pour la fiche d'urgence | faible |
| Décision automatisée sur un enfant | l'assistant IA ne prend pas de décision : il propose | faible ; à conserver |

## 6. Actions recommandées

1. **Décider et écrire** la qualité de responsable de traitement et les durées de conservation marquées **[à décider]** ; les afficher dans la politique de confidentialité.
2. **Information à l'activation** des modules santé, position et coparentalité (texte court, case à cocher datée dans `user_consent_log`, retrait possible).
3. **Chiffrement applicatif** des champs de santé et du journal parental (`APP_ENCRYPTION_KEY` existe déjà ; il faut migrer les colonnes et gérer la rotation) : chantier à part, avec essai de restauration.
4. **Suppression de compte** : expliquer clairement que le contenu reste dans la famille, et proposer « supprimer aussi mes contenus » pour les comptes qui le demandent.
5. **Désactiver 1min.ai et Tavily** par défaut pour les familles qui ont activé la santé ou les enfants, ou les signaler dans l'interface (indication « service externe »).
6. **Contrats de sous-traitance** (Stripe, hébergeur, SMTP) et vérification des transferts hors UE.
7. **Exécuter la migration des anciennes images** (`docs/MIGRATION_UPLOADS.md`).
8. **Faire relire ce document par un juriste** avant la mise en vente.
