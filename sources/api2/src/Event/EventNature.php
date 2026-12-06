<?php

namespace App\Event;

/**
 * Nature d'un événement (FEATURE_EVENT_NATURE.md § 3) : code enregistré dans `kp_evenement.nature` et libellés.
 * Les codes sont stables ; ce qui dépend du règlement (priorité, proposition, Championnats de France, rubrique 7.2)
 * est dans le catalogue versionné par saison EventNatureRules (ADR-0004).
 */
enum EventNature: string
{
    case InternationalOfficial = 'INTERNATIONAL_OFFICIAL';
    case FinalMulti = 'FINAL_MULTI';
    case FinalSingle = 'FINAL_SINGLE';
    case CupFinal = 'CUP_FINAL';
    case DayMulti = 'DAY_MULTI';
    case DaySingle = 'DAY_SINGLE';
    case InternationalOther = 'INTERNATIONAL_OTHER';
    case Other = 'OTHER';

    private const LABELS = [
        'INTERNATIONAL_OFFICIAL' => ['fr' => 'Compétition internationale officielle', 'en' => 'Official international competition'],
        'FINAL_MULTI' => ['fr' => 'Finale de championnats (plusieurs divisions)', 'en' => 'Championship finals (several divisions)'],
        'FINAL_SINGLE' => ['fr' => 'Finale de championnat (une division)', 'en' => 'Championship final (one division)'],
        'CUP_FINAL' => ['fr' => 'Finale de Coupe de France', 'en' => 'French Cup final'],
        'DAY_MULTI' => ['fr' => 'Journée multiple nationale', 'en' => 'Multiple national gameday'],
        'DAY_SINGLE' => ['fr' => 'Journée simple nationale', 'en' => 'Single national gameday'],
        'INTERNATIONAL_OTHER' => ['fr' => 'Tournoi international non officiel', 'en' => 'Unofficial international tournament'],
        'OTHER' => ['fr' => 'Autre (régional, tournoi, divers)', 'en' => 'Other (regional, tournament, misc.)'],
    ];

    /** Libellé en français, ou en anglais pour toute autre langue que `fr`. */
    public function label(string $lang): string
    {
        return self::LABELS[$this->value][$lang === 'fr' ? 'fr' : 'en'];
    }
}
