<?php

namespace App\Designation;

/**
 * État d'une case du suivi de couverture (FEATURE_DESIGNATIONS.md D26) : rouge = rôle requis non pourvu ; vert = pourvu
 * dès la première Désignation (une personne sans email ou du club d'une équipe engagée est signalée par l'alerte de son
 * titulaire, sans changer la couleur) ; vide = facultatif non pourvu.
 */
enum CoverageStatus: string
{
    case Red = 'red';
    case Green = 'green';
    case Empty = 'empty';
    case NotApplicable = 'not_applicable';

    /** @param list<CoverageHolder> $holders */
    public static function of(Requirement $requirement, array $holders): self
    {
        if ($requirement === Requirement::NotApplicable) {
            return self::NotApplicable;
        }
        if ($holders === []) {
            return $requirement === Requirement::Required ? self::Red : self::Empty;
        }

        return self::Green;
    }
}
