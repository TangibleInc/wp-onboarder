<?php
/**
 * What's left of the framework's traps.php: the wiring. Everything else is
 * src/Traps.php now. This part calls into the wizard (pending_questions,
 * build_facts, get_setup_url), so it moves when the wizard does. Not loaded,
 * not shipped; kept as the source to port from.
 */
namespace tangible\onboarding;

/**
 * Wire traps for one plugin; called by register_wizard() with whether this
 * load consumed the plugin's activation.
 */
function register_traps($plugin, $just_activated) {
  $name = $plugin->name;
  if (empty($plugin->version)) return;

  // Before the redirect checks on the same hook (priority 10 and 11).
  add_action('admin_init', function () use ($name, $plugin, $just_activated) {
    $update = detect_update($name, (string) $plugin->version, $just_activated);
    if ($update) fire_traps($name, $update['from'], (string) $plugin->version);
  }, 5);

  // After every activation redirect (priority 10): activation wins a tie, and
  // the trap's flag waits for the next load.
  add_action('admin_init', function () use ($name, $plugin) {
    if (!trap_redirect_due($name)) return;
    delete_option(trap_redirect_flag($name));
    if (!pending_questions(\tangible\onboarding\resolve_plan($name, build_facts($name)))) return;
    mark_onboarded($name);
    wp_safe_redirect(get_setup_url($plugin));
    exit;
  }, 11);
}
