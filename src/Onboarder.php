<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

\defined('ABSPATH') || exit;

/**
 * The setup wizard's entry point.
 *
 * Registration and the wizard itself aren't ported yet: what's left of the
 * framework's onboarding module sits in legacy/ and moves here file by file.
 */
final class Onboarder {
    /**
     * Version of what the onboarder stores (options and their shape). A copy
     * that finds a newer number than its own leaves that state alone.
     */
    public const SCHEMA = 1;
}
