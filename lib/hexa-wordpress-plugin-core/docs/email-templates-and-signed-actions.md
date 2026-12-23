# Email templates and signed actions

## Email templates

`Hexa\PluginCore\EmailTemplates` lives in `src/EmailTemplates/`. The host
owns template IDs, defaults, the available shortcodes, sample values, and live
values. Set the six fields with keys `from`, `to`, `reply_to`, `subject`,
`body`, and `signature`. Body and signature accept ordinary WordPress post
HTML. A registered shortcode interpolates a scalar value in one pass. Pass
plain text and plain URLs by default. Plugins can register specific
shortcodes as HTML sections using the last `EmailTemplate` constructor
argument. Core sanitizes those sections and displays them with sample images
in Preview. Review mail is sent as HTML with a plain-text MIME alternative
that includes the link destinations.

Create one `EmailTemplates` with the plugin prefix. Add each `EmailTemplate`
with its ID, label, defaults, and sample values keyed by shortcode. Call
`EmailTemplates::send($id, $data)` to render and send a live message. Each
address field accepts one mailbox, with an optional display name.

Create an `EmailTemplateEditor` with the same service, plugin prefix, and admin
capability. Register it from the host's bootstrap and echo its `render()` on
the selected email tab. Its nonce- and capability-guarded AJAX endpoint supports
saving, previewing unsaved sample HTML and sending a test. The test recipient
comes from the signed-in user's account or a server-side callback supplied by
the host. It cannot be set in the AJAX request.

## Signed actions

`Hexa\PluginCore\SignedActions` lives in `src/SignedActions/`. Create a
`SignedActionPage` with a unique WordPress action, action-to-button labels and
a callback receiving the exact record ID and action. The callback returns true
after the host records the decision. Register the page from the host bootstrap
and call `url($record, $action)` when composing an email. For example, use a
stable submission ID as the record, with `approve` and `deny` as action keys.

The signed token is bound to the site, route, record, action and expiration.
New links use the front-end /hexa-confirm-action/ path and also work on sites that restrict wp-admin. Existing admin-post hooks remain for older links on servers that allow them.
Only its hash and expiration are stored, without autoloading. GET reads the
token and displays the button without changing storage. POST atomically
consumes the matching token before calling the host. A link can be consumed
once, expires after seven days, and works without login or cookies. Responses
disable caching, indexing, referrals and embedding. Keep decisions idempotent
at the host record level, since two separately issued links can address one
record. If the callback fails after claim, check the record before issuing a
fresh link or resolving the decision in the administrator dashboard. Pass the host's dashboard as the optional `retry_url` to show a retry link on the failure page.

Run `php tests/email-templates.php` and `php tests/signed-actions.php`.
For a live integration, test both WordPress route hooks, SMTP delivery and
signed-out browser confirmation on the specific site.
