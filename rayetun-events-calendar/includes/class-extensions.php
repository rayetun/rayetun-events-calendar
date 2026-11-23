<?php
/**
 * Connection point for add-ons such as RayEtun Accessible Events Calendar Pro.
 *
 * The free plugin contains no premium code. A separate add-on plugin connects
 * itself through the hooks documented here.
 *
 * @package RayEtun\EventsCalendar
 */

namespace RayEtun\EventsCalendar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add-on registry, and the list of every hook an add-on can use.
 *
 * PHP hooks
 * - action `rayec_loaded`            Fires once the free plugin is ready. Add-ons boot here.
 * - filter `rayec_addons`            Register an add-on: array( 'slug' => array( 'name' => '', 'version' => '' ) ).
 * - filter `rayec_admin_config`      Add data to window.rayecAdmin for the dashboard app.
 * - action `rayec_admin_enqueue`     Enqueue add-on scripts on the dashboard screen (after the app's own).
 * - action `rayec_register_rest`     Register extra routes in the rayec/v1 namespace.
 * - action `rayec_event_saved`       After an event is saved and its occurrences rebuilt.
 * - filter `rayec_event_data`        Event data returned by Event::get().
 * - filter `rayec_guard_issues`      Accessibility Guard issues for an event.
 * - filter `rayec_single_before` / `rayec_single_after`  HTML around the single-event description.
 *
 * Registration (extension API 2)
 * - constant `RAYEC_EXTENSION_API`   The version of these hooks. Check it rather than the plugin version.
 * - filter `rayec_registration_fields`     Extra HTML inside the registration form, before the button.
 * - filter `rayec_registration_validate`   Errors for a submitted registration, keyed by field.
 * - filter `rayec_registration_data`       Extra data stored with a registration (JSON).
 * - filter `rayec_registration_status`     The status a new registration starts with: "confirmed" or "pending".
 * - filter `rayec_registration_when_full`  Return "waitlisted" to accept a registration on a full date.
 * - filter `rayec_registration_redirect`   Where someone goes after registering (a checkout, say).
 * - filter `rayec_registration_rate_limit` New bookings one connection may make in an hour (20; 0 for no limit).
 * - filter `rayec_few_places_left`        How few places left is shown on the calendar (a fifth, at least 3).
 * - filter `rayec_registration_email`      A registration email before it is sent.
 * - filter `rayec_registration_admin_statuses`  Statuses an organiser can set from the dashboard.
 * - action `rayec_registration_created`    After a registration is written: ( $id, $event, $token ).
 * - action `rayec_registration_status_changed`  ( $id, $status, $old, $by ).
 * - action `rayec_event_status_changed`   An event was cancelled, postponed, moved online or reinstated: ( $id, $new, $old ). Fires however the status was changed.
 *
 * Dates, deletion and import (extension API 3)
 * - action `rayec_occurrences_rebuilt` An event's dates were worked out again: ( $event_id, $count ).
 * - action `rayec_event_deleted`       Before an event is deleted for good (not binned): ( $event_id ).
 *                                      Its dates and bookings can still be read.
 * - filter `rayec_import_sources`      Add an import source: 'key' => array( 'label', 'read' => callable ).
 *                                      See Rest::import_sources() for what `read` returns.
 *
 * Booking with an add-on's own choices (extension API 4)
 * - action `rayec_event_saved`         Now also given what was sent: ( $id, $data ). Read an add-on's
 *                                      own `rayec.eventPayload` fields from $data and clean them.
 * - filter `rayec_registration_places_field` The "Number of places" field: ( $html, $event, $values, $errors ).
 *                                      Keep a field named rayec_rsvp_places with the total, and send a
 *                                      bubbling "rayec-places" event when it changes.
 * - filter `rayec_registration_values` What was submitted, before it is checked: ( $values, $event ).
 * - filter `rayec_registration_reserve` Refuse a booking while the date is locked: ( null, $event,
 *                                      $input, $places, $status ). Return WP_Error; data "field" names
 *                                      the field to show it beside. The error list at the top of the
 *                                      form links to the element with the ID rayec-rsvp-{event}-{field}.
 * - filter `rayec_confirmation_details` Lines of the confirmation email's details: ( $lines, $row, $event ).
 *
 * Who is coming (extension API 5)
 * - filter `rayec_registration_view`   A booking as the dashboard sees it: ( $view, $row ). Add your own
 *                                      keys for `rayec.attendeeRowExtra` and `rayec.attendeeColumns`.
 *
 * Tickets (extension API 6)
 * - filter `rayec_confirmation_attachments` Files attached to a confirmation email, after the calendar
 *                                      file: ( array(), $row, $event ), each array( content, name, type ).
 * - filter `rayec_my_bookings_row`     HTML under one booked date in someone's bookings: ( '', $row, $event ).
 *
 * - filter `rayec_settings_defaults`   Defaults for an add-on's own settings keys.
 * - filter `rayec_sanitize_settings`   ( $current, $input ): copy an add-on's keys across, cleaned.
 *
 * JavaScript hooks (wp.hooks)
 * - filter `rayec.screens`           Add dashboard screens: { path, label, icon, component, manage }.
 *                                    `icon` is a name from the dashboard's set or the add-on's own
 *                                    24×24 SVG path data, drawn as a line; `manage` limits the
 *                                    screen to people who can change settings.
 * - filter `rayec.eventPayload`      Change the data sent when an event is saved from the drawer.
 * - filter `rayec.attendeeColumns`   Add columns to the attendee list: { key, label, value( registration ) }.
 *                                    Each shows under the person and in the CSV; `list: false` keeps it
 *                                    to the CSV (API 5).
 * - filter `rayec.attendeeRowExtra`  Something of an add-on's own in a person's details in Who is
 *                                    coming (API 5): ( null, registration, { eventId, reload, notify,
 *                                    badges } ). Return an element, or null. Call reload() after
 *                                    changing a booking. `badges` is true where the row shows the
 *                                    add-on's `rayec.attendeeBadges`, so they need not be repeated.
 * - filter `rayec.attendeeBadges`    Short labels beside a person's status in Who is coming (API 5):
 *                                    ( [], registration, { eventId } ) → [ { key, label, tone } ], tone
 *                                    being "good", "warn", "muted" or empty.
 * - filter `rayec.attendeeFilters`   Ways to narrow Who is coming (API 5): { key, label,
 *                                    test( registration ) }. Shown only while someone matches.
 * - filter `rayec.drawerPanels`      Sections in the event drawer: { key, title, tab, render( { event,
 *                                    set } ) }. `tab` places it at the end of one of the drawer's tabs:
 *                                    general, place, details, bookings (the booking settings) or people
 *                                    (Who is coming, API 5). Without one it gets a tab of its own.
 *                                    Save their fields with `rayec.eventPayload`.
 * - filter `rayec.settingsFields`    Fields on the Settings screen: { key, label, help, render( props ) },
 *                                    given { form, set }. They save with the rest; clean them in PHP.
 * - filter `rayec.homeCards`         Cards on Home: { key, render( dashboardData ) }.
 * - filter `rayec.eventsColumns`     Columns after the built-in ones on Events: { key, label, value( event ) }.
 * - filter `rayec.eventsBulkActions` Bulk actions on Events: { action, label, run( ids ) }, where run
 *                                    returns a promise of the message to show.
 * - filter `rayec.importSources`     Panels on Import for a source added with `rayec_import_sources`:
 *                                    { key, title, render( { read, reading } ) }. Call read( fields )
 *                                    and the fields reach the PHP callable with `from` set to key.
 *
 * Every JavaScript filter is read once all the scripts on the page have run, so
 * an add-on's script may load before the dashboard's or after it.
 *
 * `window.rayec.ui` holds the dashboard's own components (Panel, Empty, Loading,
 * ErrorNote, PageHeader, StatusBadges, OccurrenceRow, Icon, bookedLabel, useLoad)
 * and `api`, `useApp` and `config`, so an add-on's screens look like the rest.
 */
class Extensions {

	/**
	 * Registered add-ons.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function addons(): array {
		/**
		 * Filters the list of connected add-ons.
		 *
		 * @param array<string, array<string, string>> $addons Add-ons keyed by slug.
		 */
		$addons = apply_filters( 'rayec_addons', array() );
		return is_array( $addons ) ? $addons : array();
	}

	/**
	 * Whether a given add-on is connected.
	 *
	 * @param string $slug Add-on slug, for example "pro".
	 * @return bool
	 */
	public static function has( string $slug ): bool {
		return isset( self::addons()[ $slug ] );
	}
}
