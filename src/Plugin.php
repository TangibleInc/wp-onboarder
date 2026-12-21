<?php

declare(strict_types=1);

namespace Tangible\Onboarder;

\defined('ABSPATH') || exit;

/**
 * One plugin's registration, as Onboarder::register() recorded it.
 *
 * This is what a step's callbacks receive as $plugin. The property names are
 * the ones the framework's plugin object used (name, title, file_path, version,
 * logo), so a step written against the framework's wizard reads the same here.
 */
final class Plugin {
    /**
     * @param string $name the plugin's slug: the key everything is recorded under
     * @param string $title the name people see
     * @param string $file_path the plugin's main file, absolute; '' when not given
     * @param string $version the plugin's version; '' when not given
     * @param string $logo URL of the plugin's own logo; '' for the default lockup
     * @param array<string, mixed> $args everything register() was given
     */
    public function __construct(
        public readonly string $name,
        public readonly string $title,
        public readonly string $file_path,
        public readonly string $version,
        public readonly string $logo,
        public readonly array $args,
    ) {
    }

    /** The plugin as WordPress lists it ("folder/file.php"), or '' with no file. */
    public function basename(): string {
        return '' === $this->file_path ? '' : plugin_basename($this->file_path);
    }
}
