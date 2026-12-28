<?php

declare(strict_types=1);

namespace App;

enum ProjectStatus: string
{
    /** The due date has passed and work is still left. */
    case Late = 'late';

    /** Not due yet, but the remaining hours will not fit before the due date. */
    case AtRisk = 'at_risk';

    /** The remaining hours fit before the due date. */
    case OnTrack = 'on_track';
}
