<!DOCTYPE html>
<html lang="fr"<?= \App\Core\SeasonTheme::htmlAttr() ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= APP_NAME ?> — Toute votre famille, un seul endroit vivant</title>
    <meta name="description" content="Calendrier partagé, tâches, documents, garde alternée, budget, santé… FamilyBoard organise le quotidien de toute la famille, en toute simplicité.">
    <script nonce="<?= \App\Core\Csp::nonce() ?>">
    (function () {
        try {
            var stored = localStorage.getItem('fb-theme');
            var theme = stored || (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            document.documentElement.setAttribute('data-theme', theme);
        } catch (e) {}
    })();
    </script>
    <link rel="icon" href="<?= BASE_URL ?>/public/icons/icon.svg" type="image/svg+xml">
    <link rel="icon" href="<?= BASE_URL ?>/public/icons/icon-192.png" type="image/png">
    <link rel="manifest" href="<?= BASE_URL ?>/public/manifest.json">
    <meta name="theme-color" content="#232A3D">
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/app.css?v=<?= APP_VERSION ?>">
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/landing.css?v=<?= APP_VERSION ?>">
    <?= \App\Core\SeasonTheme::headTags() ?>
    <link rel="stylesheet" href="<?= ASSETS_URL ?>/css/fonts.css?v=<?= APP_VERSION ?>">
</head>
<body>
<div class="landing">

    <nav class="landing-nav">
        <div class="landing-logo">
            <span class="logo-icon"><?= \App\Core\SeasonTheme::logo('🏠') ?></span>
            <span><?= APP_NAME ?></span>
        </div>
        <button type="button" class="landing-burger" id="landing-burger" aria-expanded="false" aria-controls="landing-menu" aria-label="Ouvrir le menu">
            <span aria-hidden="true">☰</span>
        </button>
        <div class="landing-nav-actions" id="landing-menu">
            <a href="#garde-partagee" class="landing-nav-link">Garde partagée</a>
            <a href="#features-detail" class="landing-nav-link">Fonctionnalités</a>
            <?php if (!empty($pricingPlans)): ?><a href="#tarifs" class="landing-nav-link">Tarifs</a><?php endif; ?>
            <a href="<?= BASE_URL ?>/faq" class="landing-nav-link">FAQ</a>
            <a href="<?= BASE_URL ?>/login" class="landing-nav-link">Connexion</a>
            <button class="theme-toggle-landing" onclick="toggleTheme()" title="Changer de thème" aria-label="Changer de thème">🌓</button>
            <a href="<?= BASE_URL ?>/register" class="btn btn-primary landing-nav-cta">Essayer<span class="landing-nav-cta-more"> gratuitement</span></a>
        </div>
    </nav>

    <header class="hero">
        <div class="hero-grid">
        <div class="hero-copy">
            <span class="hero-eyebrow">✨ Nouveau : messagerie de la famille &amp; scan de courrier</span>
            <h1>Toute votre famille,<br><em>un seul endroit vivant.</em></h1>
            <p class="hero-subtitle">
                Calendrier partagé, tâches, documents, garde alternée, budget, santé…
                FamilyBoard organise le quotidien de toute la famille, en toute simplicité.
            </p>
            <div class="hero-actions">
                <a href="<?= BASE_URL ?>/register" class="btn btn-primary">Créer ma famille — c'est gratuit</a>
                <a href="<?= BASE_URL ?>/login" class="btn btn-secondary">Se connecter</a>
            </div>
            <div class="hero-trust">
                <span>🔒 Hébergement privé</span>
                <span>🇫🇷 Conçu en France</span>
                <span>👨‍👩‍👧‍👦 Pensé pour les familles</span>
            </div>
        </div>

        <div class="hero-mockup-wrap">
        <div class="hero-mockup" aria-hidden="true">
            <div class="hero-mockup-inner">
                <div class="hero-mockup-bar">
                    <strong>Bonjour Camille 👋</strong>
                    <span class="hero-mockup-avatar"></span>
                </div>
                <div class="hero-mockup-stats">
                    <div class="hero-mockup-stat"><span>TÂCHES</span><strong>3</strong></div>
                    <div class="hero-mockup-stat"><span>BUDGET</span><strong>68%</strong></div>
                </div>
                <div class="hero-mockup-agenda">
                    <div class="hero-mockup-ev"><span style="background:var(--accent)"></span>16h30 · École Léo</div>
                    <div class="hero-mockup-ev"><span style="background:var(--success)"></span>14h00 · Pédiatre</div>
                </div>
            </div>
        </div>
        </div>
        </div>
    </header>

    <section class="landing-section cp-section" id="garde-partagee">
        <div class="cp-spot reveal">
            <div class="cp-copy">
                <span class="cp-kicker">⭐ Notre module signature</span>
                <h2>La garde partagée, enfin <em>simple et sereine</em></h2>
                <p class="cp-lead">Séparés, vous restez parents à plein temps. FamilyBoard donne aux deux foyers un planning clair, un journal de communication fiable et un accès cloisonné pour l'autre parent — sans que personne n'ait à tout réexpliquer.</p>
                <ul class="cp-points">
                    <li>
                        <span class="cp-point-icon" aria-hidden="true">📅</span>
                        <div><strong>Un planning qui épouse votre organisation</strong>
                        <span>Semaine sur deux, un week-end sur deux + un jour fixe, vacances scolaires réparties à part, ou jour par jour pour les cas atypiques.</span></div>
                    </li>
                    <li>
                        <span class="cp-point-icon" aria-hidden="true">📝</span>
                        <div><strong>Un journal parental qui fait foi</strong>
                        <span>Messages horodatés, jamais modifiables ni supprimables, messages vocaux et accusés de lecture : une trace claire, sans dispute sur « qui a dit quoi ».</span></div>
                    </li>
                    <li>
                        <span class="cp-point-icon" aria-hidden="true">🔒</span>
                        <div><strong>Un accès co-parent réellement cloisonné</strong>
                        <span>L'autre parent ne voit que ce qui concerne l'enfant — planning, journal, documents et événements liés — jamais le reste de votre vie de famille. Il peut proposer des jours de garde depuis son accès.</span></div>
                    </li>
                    <li>
                        <span class="cp-point-icon" aria-hidden="true">⚖️</span>
                        <div><strong>Dépenses partagées et dossiers de litige</strong>
                        <span>Partagez une dépense avec le co-parent en un clic, et si les choses se compliquent, constituez un dossier horodaté avec un lien de partage sécurisé pour un avocat ou un médiateur.</span></div>
                    </li>
                </ul>
                <div class="cp-actions">
                    <a href="<?= BASE_URL ?>/register" class="btn btn-primary cp-cta"><?= (!empty($pricingPlans) && $trialDays > 0) ? 'Essayer la garde partagée — ' . (int)$trialDays . ' jours offerts' : 'Organiser notre garde' ?></a>
                    <a href="#features-detail" class="cp-link" onclick="var r=document.getElementById('mc-garde'); if (r) r.checked = true;">Voir les modules de garde →</a>
                </div>
                <p class="cp-note"><?= (!empty($pricingPlans) && $trialDays > 0) ? 'Commencez sans carte bancaire ; l\'essai de ' . (int)$trialDays . ' jours s\'applique à votre premier abonnement.' : 'Créez votre famille en quelques minutes.' ?> L'autre parent est invité par un simple code.</p>
            </div>

            <div class="cp-visual" aria-hidden="true">
                <div class="cp-cal">
                    <div class="cp-cal-head">
                        <strong>Planning de garde</strong>
                        <span>Un week-end sur deux + le mercredi</span>
                    </div>
                    <div class="cp-cal-dow"><span>L</span><span>M</span><span>M</span><span>J</span><span>V</span><span>S</span><span>D</span></div>
                    <div class="cp-cal-grid">
                        <?php for ($d = 0; $d < 35; $d++):
                            $w = intdiv($d, 7); $dow = $d % 7;
                            $b = $dow === 2 || ($dow >= 5 && $w % 2 === 0); ?>
                            <span class="cp-day <?= $b ? 'cp-b' : 'cp-a' ?>"><?= $d + 1 <= 31 ? $d + 1 : $d - 30 ?></span>
                        <?php endfor; ?>
                    </div>
                    <div class="cp-legend"><span><i class="cp-a"></i> Parent 1</span><span><i class="cp-b"></i> Parent 2</span></div>
                </div>
                <div class="cp-msg">
                    <div class="cp-msg-top"><span>🎙️ Message vocal · 0:18</span><span>Aujourd'hui 18:42</span></div>
                    <p>« Léo a bien mangé, ses affaires de sport sont dans le sac. »</p>
                    <div class="cp-msg-foot"><span>✓✓ Lu à 19:05</span><span>🔒 Non modifiable</span></div>
                </div>
            </div>
        </div>
    </section>

    <?php
    // Contenu partagé avec les info-bulles d'aide « Comment ça marche » affichées dans
    // l'application (voir App\Core\ModuleGuide) — une seule source de vérité.
    $modCats = \App\Core\ModuleGuide::CATEGORIES;
    $modByCat = \App\Core\ModuleGuide::byCategory();
    $modCount = array_sum(array_map('count', $modByCat));
    $modFirst = array_key_first($modByCat);
    ?>
    <section class="landing-section modules-section" id="features-detail">
        <div class="section-heading reveal">
            <span class="kicker"><?= (int)$modCount ?> modules, une seule application</span>
            <h2>Tout ce dont votre famille a besoin, réuni au même endroit</h2>
            <p>Choisissez un univers pour découvrir ses modules. Activez seulement ceux qui vous servent : le reste reste invisible.</p>
        </div>
        <div class="mod-explorer">
            <?php foreach ($modByCat as $cat => $_g): ?>
                <input type="radio" name="mod-cat" id="mc-<?= $cat ?>" class="mod-radio" <?= $cat === $modFirst ? 'checked' : '' ?>>
            <?php endforeach; ?>

            <div class="mod-nav" role="tablist" aria-label="Univers de modules">
                <?php foreach ($modByCat as $cat => $g): ?>
                    <label for="mc-<?= $cat ?>" class="mod-pill mod-pill-<?= $cat ?>" role="tab">
                        <span class="mod-pill-icon"><?= $modCats[$cat][0] ?></span>
                        <span class="mod-pill-label"><?= htmlspecialchars($modCats[$cat][1]) ?></span>
                        <span class="mod-pill-count"><?= count($g) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>

            <div class="mod-panels">
                <?php foreach ($modByCat as $cat => $g): ?>
                    <div class="mod-panel mod-panel-<?= $cat ?>" role="tabpanel">
                        <p class="mod-panel-intro"><span aria-hidden="true"><?= $modCats[$cat][0] ?></span> <?= htmlspecialchars($modCats[$cat][2]) ?></p>
                        <div class="mod-grid">
                            <?php foreach ($g as $f): ?>
                                <details class="mod-card">
                                    <summary>
                                        <span class="mod-card-icon" aria-hidden="true"><?= $f['icon'] ?></span>
                                        <span class="mod-card-text">
                                            <strong><?= htmlspecialchars($f['title']) ?><?php if (!empty($f['badge'])): ?> <em class="mod-card-badge"><?= htmlspecialchars($f['badge']) ?></em><?php endif; ?></strong>
                                            <small><?= htmlspecialchars($f['tagline']) ?></small>
                                        </span>
                                        <span class="mod-card-chevron" aria-hidden="true"></span>
                                    </summary>
                                    <ul class="mod-card-points">
                                        <?php foreach ($f['points'] as $pt): ?><li><?= htmlspecialchars($pt) ?></li><?php endforeach; ?>
                                    </ul>
                                </details>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <style>
        /* Règles générées : un radio « coché » affiche son univers et surligne sa pastille. */
        <?php foreach ($modByCat as $cat => $_g): ?>
        #mc-<?= $cat ?>:checked ~ .mod-nav .mod-pill-<?= $cat ?> { background: var(--primary); color: #fff; border-color: var(--primary); box-shadow: 0 8px 20px -8px color-mix(in srgb, var(--primary) 70%, transparent); }
        #mc-<?= $cat ?>:checked ~ .mod-nav .mod-pill-<?= $cat ?> .mod-pill-count { background: rgba(255,255,255,.25); color: #fff; }
        #mc-<?= $cat ?>:checked ~ .mod-panels .mod-panel-<?= $cat ?> { display: block; }
        #mc-<?= $cat ?>:focus-visible ~ .mod-nav .mod-pill-<?= $cat ?> { outline: 2px solid var(--accent); outline-offset: 2px; }
        <?php endforeach; ?>
    </style>

    <section class="landing-section plus-section" id="au-dela">
        <div class="section-heading reveal">
            <span class="kicker">Au-delà des modules</span>
            <h2>Une application qui vous fait gagner du temps</h2>
            <p>Ce qui relie les modules entre eux : retrouver, être prévenu, ne rien oublier, rester en sécurité.</p>
        </div>
        <div class="plus-grid">
            <?php
            $plus = [
                ['🔎', 'Recherche et création express', 'Ctrl+K retrouve une page, une action ou un contenu (tâche, contact, document…). Le bouton ＋ Créer et les raccourcis clavier évitent de passer par les menus.'],
                ['✅', '« À faire aujourd\'hui »', 'Tâches en retard, événements, prises de médicaments, anniversaires, échéances, stock qui périme : une seule carte, tous modules confondus.'],
                ['🔔', 'Des notifications qui servent', 'Centre de notifications (non lues, toutes), push même application fermée, rappels automatiques et préférences réglables par catégorie.'],
                ['⭐', 'Un menu qui s\'adapte', 'Six univers (Famille, Coparentalité, Maison, Enfants, Finances, Documents), vos favoris et vos modules récents en tête, univers repliables, barre mobile reprenant vos favoris.'],
                ['📬', 'Messagerie et scan de courrier', 'Une boîte e-mail partagée par la famille et une adresse de scan : un PDF ou une photo transférés sont lus (OCR) et rangés dans Documents.'],
                ['👥', 'Des accès sur mesure', 'Administrateur, membre, ado (modules sensibles masqués), co-parent cloisonné — et des liens sans compte pour la baby-sitter ou la tablette murale.'],
                ['☁️', 'Cloud intégré', 'Selon votre offre : espace Nextcloud pour vos fichiers, agenda et contacts synchronisés avec votre téléphone (CalDAV / CardDAV).'],
                ['🔐', 'Sécurité et vie privée', 'Double authentification, liste des appareils connectés, coffre-fort chiffré, export de vos données. Aucune publicité tierce, aucune revente.'],
                ['🎉', 'Aux couleurs des fêtes', 'À Noël, à Halloween, à la Saint-Valentin, à Pâques ou au Nouvel an, toute l\'application se pare de son décor de fête, du mode clair au mode sombre.'],
            ];
            foreach ($plus as [$pi, $pt, $pd]): ?>
                <div class="plus-tile reveal">
                    <span class="plus-icon" aria-hidden="true"><?= $pi ?></span>
                    <h3><?= htmlspecialchars($pt) ?></h3>
                    <p><?= htmlspecialchars($pd) ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="landing-section diff-section">
        <div class="section-heading reveal">
            <span class="kicker">Notre différence</span>
            <h2>Ce que les autres applications familiales ne font pas</h2>
            <p>Cozi, FamilyWall, OurHome… la plupart couvrent le calendrier et les tâches. FamilyBoard va bien au-delà, avec des modules pensés pour les situations réelles des familles d'aujourd'hui — recomposées, en litige, avec des enfants scolarisés.</p>
        </div>
        <div class="diff-grid">
            <div class="diff-item reveal">
                <div class="diff-mark">✓</div>
                <div>
                    <h4>La garde alternée la plus flexible du marché</h4>
                    <p>Semaine sur deux, un weekend sur deux + un jour fixe, périodes de vacances avec répartition dédiée, ou peinture jour par jour pour les cas atypiques — avec un journal d'activité horodaté et infalsifiable entre les deux parents, ce qu'aucun concurrent grand public ne propose.</p>
                </div>
            </div>
            <div class="diff-item reveal">
                <div class="diff-mark">✓</div>
                <div>
                    <h4>Un accès co-parent réellement cloisonné</h4>
                    <p>L'autre parent ne voit que ce qui concerne l'enfant partagé — planning, journal, documents liés — jamais le reste de votre vie de famille. Une nuance que les applications de garde partagée classiques ne font pas.</p>
                </div>
            </div>
            <div class="diff-item reveal">
                <div class="diff-mark">✓</div>
                <div>
                    <h4>Des dossiers de litige, une première</h4>
                    <p>Historique d'échanges horodaté, preuves centralisées et lien de partage sécurisé vers un tiers (avocat, médiateur, assurance) — une fonction qu'aucune application familiale grand public n'offre aujourd'hui.</p>
                </div>
            </div>
            <div class="diff-item reveal">
                <div class="diff-mark">✓</div>
                <div>
                    <h4>Un suivi scolaire connecté aux comptes de la famille</h4>
                    <p>Notes, absences et bulletins par enfant, avec la possibilité de lier la fiche d'un enfant au compte d'un membre ou d'un co-parent pour un accès en lecture seule — sans jamais lui donner la main sur les données des autres enfants.</p>
                </div>
            </div>
            <div class="diff-item reveal">
                <div class="diff-mark">✓</div>
                <div>
                    <h4>Un vrai réseau social privé, pas juste un fil d'actualité</h4>
                    <p>Abonnements mutuels, messages privés, et partage possible avec une famille amie si la relation est acceptée des deux côtés — la convivialité d'un réseau social, sans qu'un inconnu ou un annonceur n'y ait jamais accès.</p>
                </div>
            </div>
            <div class="diff-item reveal">
                <div class="diff-mark">✓</div>
                <div>
                    <h4>Zéro publicité tierce, zéro revente de données</h4>
                    <p>FamilyBoard vit de ses abonnements, pas de vos données. Aucune régie publicitaire externe, aucun tracking. Vous pouvez occasionnellement voir un encart présentant un autre service d'ABHD, l'éditeur de FamilyBoard.</p>
                </div>
            </div>
            <div class="diff-item reveal">
                <div class="diff-mark">✓</div>
                <div>
                    <h4>Tout au même endroit</h4>
                    <p>Calendrier, budget, projets, garanties, courriers, additions entre proches… plus besoin de jongler entre une dizaine d'applications différentes pour organiser votre foyer.</p>
                </div>
            </div>
            <div class="diff-item reveal">
                <div class="diff-mark">✓</div>
                <div>
                    <h4>Un design soigné, pas surchargé</h4>
                    <p>Une interface épurée pensée dans le détail, sans pop-ups qui parasitent votre quotidien.</p>
                </div>
            </div>
            <div class="diff-item reveal">
                <div class="diff-mark">✓</div>
                <div>
                    <h4>Installable comme une app native</h4>
                    <p>Ajoutez FamilyBoard à votre écran d'accueil et recevez des notifications, sans passer par un store.</p>
                </div>
            </div>
            <div class="diff-item reveal">
                <div class="diff-mark">✓</div>
                <div>
                    <h4>Mode sombre & clair</h4>
                    <p>Une expérience agréable à toute heure de la journée, sur mobile comme sur ordinateur.</p>
                </div>
            </div>
            <div class="diff-item reveal">
                <div class="diff-mark">✓</div>
                <div>
                    <h4>Un compte, toute la famille</h4>
                    <p>Invitez vos proches par simple code et gérez les accès de chacun — y compris un accès co-parent restreint — depuis les réglages.</p>
                </div>
            </div>
        </div>
    </section>

    <?php if (!empty($testimonials)): ?>
    <section class="landing-section">
        <div class="section-heading reveal">
            <span class="kicker">Témoignages</span>
            <h2>Ce qu'en disent les familles</h2>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:1.25rem;max-width:1100px;margin:0 auto">
            <?php foreach ($testimonials as $t): ?>
            <div class="card reveal" style="padding:1.25rem;display:flex;flex-direction:column;gap:.5rem">
                <?php if ($t['rating']): ?><div><?= str_repeat('⭐', (int)$t['rating']) ?></div><?php endif; ?>
                <p style="margin:0;font-style:italic">« <?= htmlspecialchars($t['content']) ?> »</p>
                <div style="color:var(--text-muted);font-size:.85rem;margin-top:auto">
                    <strong><?= htmlspecialchars($t['author_name']) ?></strong><?= $t['author_role'] ? ' — ' . htmlspecialchars($t['author_role']) : '' ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if (!empty($pricingPlans)): ?>
    <?php $highlightIdx = intdiv(count($pricingPlans), 2); ?>
    <section class="landing-section pricing-section" id="tarifs">
        <div class="section-heading reveal">
            <span class="kicker">Tarifs</span>
            <h2>Un tarif pour chaque famille</h2>
            <p>Aucune carte requise pour commencer. Passez à un abonnement payant quand votre famille est prête, avec <?= $trialDays ?> jours d'essai gratuit.</p>
        </div>
        <div class="pricing-grid">
            <div class="pricing-card reveal">
                <h3>Gratuit</h3>
                <div class="pricing-amount">0 €</div>
                <p class="pricing-desc">Mur, calendrier, tâches, chat, répertoire et anniversaires — sans limite de temps.</p>
                <a href="<?= BASE_URL ?>/register" class="btn btn-secondary pricing-cta">Commencer</a>
            </div>
            <?php foreach ($pricingPlans as $i => $p): ?>
            <div class="pricing-card reveal <?= $i === $highlightIdx ? 'pricing-card-featured' : '' ?>">
                <?php if ($i === $highlightIdx): ?><span class="pricing-badge">LE PLUS CHOISI</span><?php endif; ?>
                <h3><?= htmlspecialchars($p['name']) ?></h3>
                <div class="pricing-amount"><?= number_format($p['price_monthly_cents'] / 100, 2, ',', ' ') ?> €<span>/mois</span></div>
                <p class="pricing-desc">
                    <?= $p['member_limit'] ? "Jusqu'à {$p['member_limit']} membres" : 'Membres illimités' ?> · tous les modules<br>
                    <?= number_format($p['price_yearly_cents'] / 100, 2, ',', ' ') ?> € / an<?= $annualDiscount > 0 ? " (-{$annualDiscount}%)" : '' ?>
                </p>
                <a href="<?= BASE_URL ?>/register" class="btn <?= $i === $highlightIdx ? 'btn-primary' : 'btn-secondary' ?> pricing-cta">Essayer <?= $trialDays ?> jours gratuits</a>
            </div>
            <?php endforeach; ?>
        </div>
        <p class="pricing-footnote">Stockage additionnel dès 1,99€/mois · Nextcloud partagé par famille</p>
    </section>
    <?php endif; ?>

    <section class="cta-section">
        <h2>Prêt à organiser votre famille ?</h2>
        <p>Créez votre espace en moins de 2 minutes. Aucune carte bancaire requise.</p>
        <div class="hero-actions">
            <a href="<?= BASE_URL ?>/register" class="btn btn-cta-final">Créer ma famille gratuitement</a>
        </div>
    </section>

    <section class="landing-section" id="newsletter-signup">
        <div class="section-heading reveal">
            <span class="kicker">Newsletter</span>
            <h2>Suivez les nouveautés FamilyBoard</h2>
            <p>Un e-mail occasionnel, jamais plus. Désinscription en un clic à tout moment.</p>
        </div>
        <form method="POST" action="<?= BASE_URL ?>/newsletter/subscribe" style="max-width:420px;margin:0 auto;display:flex;gap:.5rem;flex-wrap:wrap;justify-content:center">
            <?= \App\Core\Csrf::field() ?>
            <input type="email" name="email" required placeholder="votre@email.fr" style="flex:1;min-width:220px">
            <button type="submit" class="btn btn-primary">S'inscrire</button>
        </form>
        <?php if (($_GET['newsletter'] ?? '') === 'ok'): ?>
            <p style="text-align:center;color:var(--success-text);margin-top:.75rem">✅ Inscription confirmée, merci !</p>
        <?php elseif (($_GET['newsletter'] ?? '') === 'invalid'): ?>
            <p style="text-align:center;color:var(--danger-text);margin-top:.75rem">Adresse e-mail invalide.</p>
        <?php elseif (($_GET['newsletter'] ?? '') === 'error'): ?>
            <p style="text-align:center;color:var(--danger-text);margin-top:.75rem">Une erreur est survenue, réessayez.</p>
        <?php endif; ?>
    </section>

    <footer class="landing-footer">
        <p>&copy; <?= date('Y') ?> <?= APP_NAME ?> — <a href="<?= BASE_URL ?>/login">Se connecter</a> · <a href="<?= BASE_URL ?>/register">Créer ma famille</a></p>
        <p><a href="<?= BASE_URL ?>/faq">FAQ</a> · <a href="<?= BASE_URL ?>/confidentialite">Confidentialité</a> · <a href="<?= BASE_URL ?>/cgu">CGU</a></p>
    </footer>
</div>
<script src="<?= ASSETS_URL ?>/js/actions-allowed.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= ASSETS_URL ?>/js/actions.js?v=<?= APP_VERSION ?>"></script>
<script src="<?= ASSETS_URL ?>/js/app.js?v=<?= APP_VERSION ?>"></script>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
// Menu de la page d'accueil sur petit écran : ouvre/ferme le panneau, se referme au choix d'un lien, à Échap ou hors du menu.
(function () {
    var nav = document.querySelector('.landing-nav'), btn = document.getElementById('landing-burger');
    if (!nav || !btn) return;
    function set(open) {
        nav.classList.toggle('menu-open', open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.setAttribute('aria-label', open ? 'Fermer le menu' : 'Ouvrir le menu');
        btn.firstElementChild.textContent = open ? '✕' : '☰';
    }
    btn.addEventListener('click', function () { set(!nav.classList.contains('menu-open')); });
    nav.addEventListener('click', function (e) { if (e.target.closest('.landing-nav-actions a')) set(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') set(false); });
    document.addEventListener('click', function (e) { if (!nav.contains(e.target)) set(false); });
})();
</script>
<script nonce="<?= \App\Core\Csp::nonce() ?>">
(function () {
    var els = document.querySelectorAll('.reveal');
    if (!('IntersectionObserver' in window) || !els.length) {
        els.forEach(function (el) { el.classList.add('is-visible'); });
        return;
    }
    var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            }
        });
    }, { threshold: 0.15, rootMargin: '0px 0px -40px 0px' });
    els.forEach(function (el) { observer.observe(el); });
})();
</script>
</body>
</html>
