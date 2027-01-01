<?php
namespace App\Core;

use App\Models\Family;
use App\Models\FamilySubscription;

/**
 * Choix des modules à activer (première connexion après l'inscription, et « Revoir mes modules » dans les réglages).
 *
 * Constat avant : les 45 modules étaient tous activés d'office et les réglages les listaient en vrac, sans description ; une famille en
 * offre gratuite voyait des modules Premium verrouillés dans son menu et dans le configurateur.
 *
 * Règles :
 *   - un module n'est CHOISISSABLE que s'il est inclus dans l'offre de la famille (FamilySubscription::isEntitled : offre gratuite =
 *     liste « sub_free_modules » des réglages admin + modules accordés à cette famille ; Premium ou essai = tous) ;
 *   - les modules hors de l'offre ne sont jamais touchés : ils restent tels quels, donc disponibles tels quels le jour du passage à
 *     Premium (les désactiver ici les cacherait après l'abonnement) ;
 *   - le serveur recalcule tout : la liste envoyée par le navigateur n'est qu'une préférence, filtrée par les modules choisissables.
 */
final class ModuleChoice
{
    /** Description courte de chaque module (une phrase), pour la carte de choix. */
    public const DESCRIPTIONS = [
        'calendar'    => 'Un agenda commun à toute la famille, avec rappels et vues par personne.',
        'tasks'       => 'Listes de tâches et de courses partagées, avec répartition entre membres.',
        'meals'       => 'Planifiez les repas de la semaine, gardez vos recettes, générez la liste de courses.',
        'stock'       => 'Ce qu\'il y a dans le frigo et le congélateur, avec dates limites.',
        'notes'       => 'Des notes rapides et partagées : codes, idées, mémos.',
        'wall'        => 'Un fil privé pour partager nouvelles et photos, rien que pour la famille.',
        'chat'        => 'Une messagerie instantanée entre les membres du foyer.',
        'mail'        => 'Une boîte e-mail de la famille et la réception automatique des documents scannés.',
        'contacts'    => 'Le répertoire de la famille : médecin, école, artisans, voisins.',
        'links'       => 'Vos liens utiles (écoles, mutuelle, impôts) réunis sur une page.',
        'albums'      => 'Albums photo partagés, sans perdre la qualité des souvenirs.',
        'wishlist'    => 'Listes de cadeaux pour éviter les doublons, surprise préservée.',
        'polls'       => 'Décidez ensemble en quelques clics : restaurant, vacances, week-end.',
        'travels'     => 'Voyages et réservations : billets, hôtels, programme, tout au même endroit.',
        'projects'    => 'Suivez vos projets familiaux : travaux, fête, déménagement.',
        'budget'      => 'Dépenses, revenus et échéances du foyer, avec des tableaux de bord clairs.',
        'deals'       => 'Notez les bons plans et promotions repérés.',
        'documents'   => 'Le classeur numérique de la famille : factures, contrats, pièces d\'identité.',
        'warranties'  => 'Garanties et factures des appareils, avec rappel avant l\'expiration.',
        'vault'       => 'Un coffre pour les informations sensibles : codes, identifiants.',
        'additions'   => 'Partagez une addition (restaurant, courses) et suivez qui doit quoi.',
        'loyalty_cards' => 'Toutes vos cartes de fidélité dans une seule application.',
        'health'      => 'Carnet de santé : vaccins, rendez-vous, antécédents de chaque membre.',
        'medication'  => 'Traitements en cours, horaires de prise et rappels.',
        'emergency'   => 'Une fiche d\'urgence par personne : allergies, contacts, groupe sanguin.',
        'location'    => 'Où sont les membres de la famille, avec leur accord.',
        'baby'        => 'Suivi de bébé : repas, sommeil, croissance, étapes.',
        'school'      => 'Scolarité des enfants : emploi du temps, devoirs, résultats, contacts.',
        'nanny'       => 'Heures et informations de la nounou ou de la garde d\'enfants.',
        'vehicles'    => 'Entretiens, assurance et contrôle technique de vos véhicules.',
        'pets'        => 'Santé et soins de vos animaux : vaccins, vétérinaire, rappels.',
        'meters'      => 'Relevés d\'eau, d\'électricité et de gaz, avec courbes de consommation.',
        'leave'       => 'Congés et absences de la famille, sur un même planning.',
        'custody'     => 'Planning de garde alternée, échanges d\'enfants, vacances scolaires.',
        'comm_log'    => 'Journal parental daté : une trace claire des échanges entre parents.',
        'disputes'    => 'Dossiers de litige : pièces, chronologie, courriers.',
        'letters'     => 'Rédigez et conservez vos courriers (résiliation, réclamation).',
        'admin_procedures' => 'Suivez vos démarches administratives et leurs échéances.',
        'employment'  => 'Suivi d\'un salarié à domicile : heures, bulletins, déclarations.',
        'family-wall' => 'Un écran d\'accueil à afficher dans la maison : agenda, météo, tâches.',
        'kiosk'       => 'Un affichage plein écran pour une tablette fixée au mur.',
        'sitter'      => 'Un accès limité et temporaire pour la baby-sitter.',
        'ai_assistant' => 'Un assistant qui répond à vos questions et ajoute des éléments pour vous.',
    ];

    /** Sélections types : slug => [libellé, icône, modules]. « all » est calculé (tous les modules choisissables). */
    public const PROFILES = [
        'essential' => ['label' => 'Essentiel', 'icon' => '🌱', 'modules' => ['calendar', 'tasks', 'chat', 'contacts', 'notes', 'wall']],
        'family' => ['label' => 'Famille avec enfants', 'icon' => '👨‍👩‍👧', 'modules' => ['calendar', 'tasks', 'meals', 'stock', 'notes', 'wall', 'chat', 'contacts',
            'albums', 'wishlist', 'polls', 'projects', 'budget', 'documents', 'warranties', 'health', 'emergency', 'school', 'baby', 'pets', 'location']],
        'separated' => ['label' => 'Parents séparés', 'icon' => '🤝', 'modules' => ['calendar', 'tasks', 'chat', 'contacts', 'custody', 'comm_log', 'additions',
            'budget', 'documents', 'health', 'school', 'emergency', 'disputes', 'letters']],
        'couple' => ['label' => 'Couple ou colocation', 'icon' => '🏠', 'modules' => ['calendar', 'tasks', 'meals', 'stock', 'notes', 'chat', 'contacts', 'budget',
            'additions', 'documents', 'warranties', 'vehicles', 'meters', 'travels', 'leave', 'wishlist', 'polls']],
        'all' => ['label' => 'Tout activer', 'icon' => '✨', 'modules' => []],
    ];

    /** Famille de menu d'un module (ModuleRegistry::SECTIONS) ; « autres » pour les modules sans entrée de menu. */
    public static function sectionOf(string $slug): string
    {
        foreach (ModuleRegistry::ITEMS as $i) {
            if (($i['module'] ?? null) === $slug && !empty($i['section'])) return $i['section'];
        }
        return in_array($slug, ['family-wall', 'kiosk', 'sitter', 'ai_assistant'], true) ? 'ecrans' : 'autres';
    }

    /** Étiquettes des familles de modules, dans l'ordre d'affichage. */
    public static function sections(): array
    {
        return ModuleRegistry::SECTIONS + ['ecrans' => 'Écrans & assistants', 'autres' => 'Autres'];
    }

    /**
     * Modules que cette famille peut choisir : tous si la facturation est inactive, l'abonnement est Premium ou en essai ;
     * sinon la liste de l'offre gratuite (réglages admin + modules accordés à la famille).
     * @return list<string>
     */
    public static function selectableSlugs(int $familyId): array
    {
        $all = array_keys(Family::MODULES);
        if (!FamilySubscription::billingEnabled() || FamilySubscription::isPremium($familyId)) return $all;
        return array_values(array_intersect($all, array_merge(FamilySubscription::freeModulesForFamily($familyId), \App\Models\FamilyPack::coveredModules($familyId))));
    }

    /**
     * Décision pure : liste des modules à DÉSACTIVER après le choix.
     * @param list<string> $selected      modules cochés (envoyés par le navigateur : jamais fiables)
     * @param list<string> $selectable    modules choisissables pour cette famille (calculés par le serveur)
     * @param list<string> $currentlyOff  modules désactivés aujourd'hui
     * @param list<string> $allSlugs      tous les modules connus
     * @return list<string>
     */
    public static function disabledAfterChoice(array $selected, array $selectable, array $currentlyOff, array $allSlugs): array
    {
        $selected = array_values(array_intersect($allSlugs, array_filter($selected, 'is_string')));   // inconnus et non-chaînes écartés
        $off = [];
        foreach ($allSlugs as $slug) {
            if (in_array($slug, $selectable, true)) {
                if (!in_array($slug, $selected, true)) $off[] = $slug;
            } elseif (in_array($slug, $currentlyOff, true)) {
                $off[] = $slug;      // hors offre : on ne touche à rien
            }
        }
        return $off;
    }

    /** Applique le choix de la famille ; renvoie [activés parmi les choisissables, désactivés, hors offre]. */
    public static function apply(int $familyId, array $selected): array
    {
        $family = Family::findById($familyId) ?? [];
        $all = array_keys(Family::MODULES);
        $selectable = self::selectableSlugs($familyId);
        $off = self::disabledAfterChoice($selected, $selectable, Family::getDisabledModules($family), $all);
        Family::setDisabledModules($familyId, $off);
        $enabled = count(array_diff($selectable, $off));
        return ['enabled' => $enabled, 'disabled' => count(array_intersect($selectable, $off)), 'locked' => count($all) - count($selectable)];
    }

    /**
     * Données de l'écran : modules par famille de menu, avec description, état coché, et à part les modules hors offre.
     * @return array{groups: list<array{key:string,label:string,items:list<array>}>, locked: list<array>, profiles: array, selectable: list<string>}
     */
    public static function catalog(int $familyId, array $disabledModules): array
    {
        $selectable = self::selectableSlugs($familyId);
        $groups = []; $locked = [];
        foreach (Family::MODULES as $slug => $m) {
            $item = ['slug' => $slug, 'label' => $m['label'], 'icon' => $m['icon'], 'description' => self::DESCRIPTIONS[$slug] ?? '',
                'checked' => !in_array($slug, $disabledModules, true)];
            if (!in_array($slug, $selectable, true)) { $locked[] = $item; continue; }
            $groups[self::sectionOf($slug)][] = $item;
        }
        $out = [];
        foreach (self::sections() as $key => $label) {
            if (!empty($groups[$key])) $out[] = ['key' => $key, 'label' => $label, 'items' => $groups[$key]];
        }
        $profiles = [];
        foreach (self::PROFILES as $k => $p) {
            $mods = $k === 'all' ? $selectable : array_values(array_intersect($p['modules'], $selectable));
            $profiles[$k] = ['label' => $p['label'], 'icon' => $p['icon'], 'modules' => $mods];
        }
        return ['groups' => $out, 'locked' => $locked, 'profiles' => $profiles, 'selectable' => $selectable];
    }
}
