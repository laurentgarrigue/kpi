<?php

namespace App\Scoring;

/** What becomes of the next match of a console whose channel is on air (FEATURE_DIRECT_OVERLAY.md § 3bis). */
enum DirectFollowOutcome: string
{
    case Sent = 'sent';
    /** Channel stopped, expired, or taken over by another table: the console stops following. */
    case Stopped = 'stopped';
    /** Ended match, opened to be read or corrected: never put on air by itself. */
    case Ended = 'ended';
    /** The match on air is still being played: the operator decides. */
    case ConfirmRunning = 'confirm_running';
    /** The match belongs to another place or pitch: the operator decides. */
    case ConfirmPitch = 'confirm_pitch';
}
