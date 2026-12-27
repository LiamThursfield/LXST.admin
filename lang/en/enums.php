<?php

/*
|--------------------------------------------------------------------------
| Enum Labels
|--------------------------------------------------------------------------
|
| Labels for enums that use the HasLabels trait, keyed by the snake case enum
| class name and then the case value, e.g.
|
| 'task_definition_status' => [
|     'active' => 'Active',
| ],
|
| Values without an entry fall back to a title case version of the value.
|
*/

return [
    'analytics_range' => [
        '7d' => 'Last 7 days',
        '30d' => 'Last 30 days',
        '90d' => 'Last 90 days',
        '12m' => 'Last 12 months',
    ],
    'booking_type' => [
        'appointment' => 'Appointment',
        'class' => 'Class or group',
        'table' => 'Table or party',
        'hire' => 'Hire or rental',
        'visit' => 'On-site visit',
        'ticket' => 'Event ticket',
        'enquiry' => 'Enquiry or quote',
    ],
    'booking_status' => [
        'requested' => 'Requested',
        'confirmed' => 'Confirmed',
        'checked_in' => 'Checked in',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
        'no_show' => 'No-show',
    ],
    'waitlist_status' => [
        'waiting' => 'Waiting',
        'booked' => 'Booked',
        'removed' => 'Removed',
    ],
    'message_channel' => [
        'email' => 'Email',
        'sms' => 'Text message',
        'whatsapp' => 'WhatsApp',
    ],
    'message_event' => [
        'booked' => 'Booked',
        'changed' => 'Changed',
        'cancelled' => 'Cancelled',
        'reminder' => 'Reminder',
        'follow_up' => 'Follow-up',
        'review_request' => 'Review request',
        'custom' => 'Message',
    ],
    'message_status' => [
        'queued' => 'Sending',
        'sent' => 'Sent',
        'failed' => 'Failed',
        'skipped' => 'Not sent',
    ],
    'payment_requirement' => [
        'none' => 'Nothing up front',
        'deposit' => 'A deposit',
        'full' => 'Full payment',
    ],
    'deposit_type' => [
        'fixed' => 'A set amount',
        'percent' => 'A percentage of the price',
    ],
    'payment_status' => [
        'pending' => 'Waiting',
        'paid' => 'Paid',
        'failed' => 'Failed',
        'expired' => 'Link ran out',
    ],
    'payment_purpose' => [
        'booking' => 'Towards the price',
        'no_show_fee' => 'No-show fee',
        'late_cancellation_fee' => 'Late cancellation fee',
    ],
    'refund_status' => [
        'pending' => 'Waiting',
        'succeeded' => 'Refunded',
        'failed' => 'Failed',
    ],
    'saved_card_status' => [
        'requested' => 'Asked for',
        'saved' => 'Saved',
        'expired' => 'Link ran out',
    ],
    'payment_method' => [
        'online' => 'Online',
        'cash' => 'Cash',
        'card' => 'Card in person',
        'other' => 'Other',
        'gift_card' => 'Gift card',
    ],
    'quote_status' => [
        'draft' => 'Draft',
        'sent' => 'Sent',
        'accepted' => 'Accepted',
        'declined' => 'Declined',
        'expired' => 'Expired',
    ],
    'invoice_status' => [
        'issued' => 'Issued',
        'sent' => 'Sent',
        'paid' => 'Paid',
        'overdue' => 'Overdue',
        'void' => 'Void',
    ],
    'gift_card_kind' => [
        'amount' => 'An amount',
        'service' => 'A service',
    ],
    'gift_card_status' => [
        'pending' => 'Waiting for payment',
        'active' => 'Ready to use',
        'used' => 'Used',
        'expired' => 'Expired',
        'cancelled' => 'Cancelled',
    ],
    'resource_type' => [
        'person' => 'Person',
        'space' => 'Space',
        'equipment' => 'Equipment',
        'vehicle' => 'Vehicle',
    ],
    'time_off_type' => [
        'holiday' => 'Holiday',
        'sickness' => 'Sickness',
        'maintenance' => 'Maintenance',
        'other' => 'Other',
    ],
    'time_off_status' => [
        'requested' => 'Requested',
        'approved' => 'Approved',
        'declined' => 'Declined',
    ],
    'service_price_type' => [
        'fixed' => 'Fixed price',
        'from' => 'From a price',
        'on_quote' => 'On quote',
    ],
    'service_option_type' => [
        'variation' => 'Variation',
        'add_on' => 'Add-on',
    ],
    'hire_unit' => [
        'hour' => 'Per hour',
        'day' => 'Per day',
    ],
    'captcha_provider' => [
        'turnstile' => 'Cloudflare Turnstile',
    ],
    'spam_reason' => [
        'honeypot' => 'The hidden spam check field was filled in',
        'too_fast' => 'Sent too soon after the form loaded',
        'invalid_token' => 'The form token had been tampered with',
        'captcha_unavailable' => 'The captcha couldn\'t be checked',
        'spam_contact' => 'Sent by a contact marked as spam',
        'marked_by_hand' => 'Marked by hand',
    ],
    'form_field_type' => [
        'text' => 'Text',
        'textarea' => 'Text area',
        'number' => 'Number',
        'date' => 'Date',
        'email' => 'Email',
        'hidden' => 'Hidden',
        'select' => 'Select',
        'crm_email' => 'Contact: email',
        'crm_title' => 'Contact: title',
        'crm_first_name' => 'Contact: first name',
        'crm_last_name' => 'Contact: last name',
        'crm_telephone' => 'Contact: telephone',
    ],
    'location_type' => [
        'premises' => 'Premises customers visit',
        'mobile' => 'Mobile, travels to customers',
        'online' => 'Online',
        'by_appointment' => 'By appointment only',
    ],
    'organisation_unit_type' => [
        'company' => 'Company',
        'location' => 'Location',
        'department' => 'Department',
    ],
    'publish_status' => [
        'published' => 'Published',
        'scheduled' => 'Scheduled',
        'expired' => 'Expired',
        'draft' => 'Draft',
    ],

    'redirect_status' => [
        'active' => 'Active',
        'scheduled' => 'Scheduled',
        'expired' => 'Expired',
        'disabled' => 'Disabled',
    ],

    'role' => [
        'super-admin' => 'Super Admin',
        'admin' => 'Admin',
        'editor' => 'Editor',
        'viewer' => 'Viewer',
    ],
    'social_media' => [
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'linkedin' => 'LinkedIn',
        'snapchat' => 'Snapchat',
        'tiktok' => 'TikTok',
        'twitter' => 'Twitter',
        'whatsapp' => 'WhatsApp',
        'youtube' => 'YouTube',
    ],
    'task_definition_status' => [
        'active' => 'Active',
        'paused' => 'Paused',
        'archived' => 'Archived',
    ],
    'task_occurrence_status' => [
        'pending' => 'Pending',
        'on-track' => 'On Track',
        'met' => 'Met',
        'missed' => 'Missed',
        'skipped' => 'Skipped',
    ],
    'template_field_type' => [
        'text' => 'Text',
        'textarea' => 'Text area',
        'number' => 'Number',
        'select' => 'Select',
        'toggle' => 'Toggle',
        'wysiwyg' => 'Rich text',
        'image' => 'Image',
        'link' => 'Link',
        'repeater' => 'Repeater',
        'component' => 'Component',
        'cms_menu' => 'Menu',
        'crm_form' => 'CRM form',
        'crm_organisation_unit' => 'CRM organisation unit',
        'crm_opening_hours' => 'CRM opening hours',
        'catalogue' => 'Catalogue',
    ],

    'template_type' => [
        'page' => 'Page',
        'layout' => 'Layout',
        'component' => 'Component',
        'repeater' => 'Repeater',
    ],

    'api_token_ability' => [
        'dj:sync' => 'DJ library sync',
        'dj:now-playing' => 'DJ now playing',
        'mcp:cms:read' => 'MCP: read CMS content',
        'mcp:cms:content' => 'MCP: edit draft pages',
        'mcp:cms:structure' => 'MCP: edit templates and menus (live)',
        'mcp:cms:publish' => 'MCP: publish pages',
        'mcp:crm:forms' => 'MCP: read and edit CRM forms (live)',
        'mcp:dj:history' => 'MCP: link DJ play history to gigs',
        'mcp:dj:matching' => 'MCP: review DJ song and artist matches',
        'mcp:dj:merge' => 'MCP: merge and clean up DJ songs and artists (can\'t be undone)',
        'mcp:dj:tags' => 'MCP: tag DJ songs',
        'mcp:dj:setlists' => 'MCP: read and edit DJ setlists',
        'mcp:dj:requests' => 'MCP: read DJ song requests',
    ],

    'mcp_outcome' => [
        'success' => 'Done',
        'denied' => 'Refused',
        'invalid' => 'Invalid',
        'rate_limited' => 'Rate limited',
        'error' => 'Error',
    ],

    'library_source' => [
        'rekordbox_xml' => 'Rekordbox XML',
        'rekordbox_db' => 'Rekordbox database',
        'cli_sync' => 'Rekordbox CLI sync',
    ],

    'import_status' => [
        'pending' => 'Waiting',
        'processing' => 'Importing',
        'completed' => 'Done',
        'failed' => 'Failed',
    ],

    'track_service' => [
        'tidal' => 'Tidal',
        'spotify' => 'Spotify',
        'beatport' => 'Beatport',
        'soundcloud' => 'SoundCloud',
    ],

    'canonical_record' => [
        'artist' => 'Artist',
        'track' => 'Track',
    ],

    'merge_action' => [
        'merge' => 'Merged',
        'split' => 'Split',
        'assign' => 'Assigned',
    ],

    'requests_mode' => [
        'open' => 'Open',
        'closed' => 'Closed',
        'scheduled' => 'Open around the gig',
    ],

    'song_list_kind' => [
        'setlist' => 'Setlist',
        'requests' => 'Requests',
    ],

    'song_list_visibility' => [
        'private' => 'Private',
        'public' => 'Public',
    ],

    'key_rule' => [
        'off' => 'Off',
        'harmonic' => 'Harmonic (Camelot)',
        'fuzzy' => 'Fuzzy',
    ],

    'setlist_builder_type' => [
        'automatic' => 'Automatic',
        'song_by_song' => 'Song by song',
        'ai' => 'Your own AI',
    ],
    'song_preference' => [
        'fresh' => 'A fresh mix each time',
        'most_played' => 'Your most played',
        'rarely_played' => 'Ones you rarely play',
    ],
    'tag_match' => [
        'any' => 'Any of them',
        'each_kind' => 'One of each kind',
        'all' => 'All of them',
    ],
    'transition_rating' => [
        'good' => 'Good',
        'ok' => 'OK',
        'clash' => 'Clash',
        'unknown' => 'Can\'t rate',
    ],

    'setlist_song_type' => [
        'must_play' => 'Must play',
        'maybe' => 'Maybe',
        'do_not_play' => 'Do not play',
    ],

    'song_tag_category' => [
        'genre' => 'Genre',
        'mood' => 'Mood',
        'moment' => 'Moment',
        'setting' => 'Setting',
        'general' => 'General',
        'energy' => 'Energy',
    ],

    'song_tag_name_status' => [
        'unmatched' => 'Unmatched',
        'matched' => 'Matched',
        'ignored' => 'Ignored',
    ],

    'song_tag_source' => [
        'manual' => 'By hand',
        'rekordbox' => 'Rekordbox',
        'ai' => 'AI',
    ],

    'request_status' => [
        'pending' => 'Pending',
        'accepted' => 'Accepted',
        'declined' => 'Declined',
        'played' => 'Played',
    ],

    'history_source' => [
        'import' => 'Imported',
        'manual' => 'Added by hand',
        'cli' => 'Live',
    ],

    'tag_kind' => [
        'allergen' => 'Allergen',
        'dietary' => 'Dietary',
        'other' => 'Other',
    ],

    'tenant_module' => [
        'bookings' => 'Bookings',
        'catalogue' => 'Catalogue',
        'cms' => 'CMS',
        'crm' => 'CRM',
        'dj' => 'DJ',
        'tracker' => 'Tracker',
    ],
    'tracker_aggregation' => [
        'sum' => 'Sum',
        'last' => 'Last',
        'min' => 'Min',
        'max' => 'Max',
        'count' => 'Count',
        'any' => 'Any',
    ],
    'tracker_comparator' => [
        'none' => 'None',
        'boolean' => 'Boolean',
        'min' => 'Min',
        'max' => 'Max',
        'between' => 'Between',
    ],
    'tracker_measure' => [
        'boolean' => 'Boolean',
        'count' => 'Count',
        'weight' => 'Weight',
        'volume' => 'Volume',
        'duration' => 'Duration',
        'energy' => 'Energy',
        'clock-time' => 'Clock Time',
    ],
    'tracker_period' => [
        'daily' => 'Daily',
        'weekly' => 'Weekly',
        'monthly' => 'Monthly',
        'yearly' => 'Yearly',
        'lifetime' => 'Lifetime',
        'one-off' => 'One Off',
    ],
    'tracker_unit' => [
        'boolean' => 'Boolean',
        'count' => 'Count',
        'kg' => 'Kg',
        'lb' => 'Lb',
        'l' => 'L',
        'ml' => 'Ml',
        'minutes' => 'Minutes',
        'hours' => 'Hours',
        'kcal' => 'Kcal',
        'time-of-day' => 'Time Of Day',
    ],
];
