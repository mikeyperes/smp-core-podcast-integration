# Press feed

A private RSS feed at `/feed/podcast-press/` for writing press releases about episodes. It is switched on in
Settings, Podcast, Press Feed, and is off by default.

## Asking for it

- Send the feed's key in the `X-Hexa-Feed-Key` header. Without it the answer is `403`.
- `limit`: how many episodes, newest first (default 20, at most 100).
- `q`: only episodes matching these words.
- `episode`: only the episode with this ID.

The answer is never cached.

## What it holds

Own elements are in the namespace `https://hexawebsystems.com/ns/podcast-press/1.0` (prefix `hexa`). An empty value is left out.

Channel: `title`, `link`, `description`, and one `hexa:show` with `hexa:name`, `hexa:description`, `hexa:url`,
`hexa:logo`, `hexa:location`, `hexa:publication`, `hexa:contact_name`, `hexa:contact_url`, `hexa:contact_email` and one
`hexa:link type="<platform>"` per show link.

Each `item`: `title`, `link`, `guid` (the episode's ID), `pubDate`, `description`, `content:encoded`, then
`hexa:episode_id`, `hexa:number`, `hexa:season`, `hexa:duration`, `hexa:summary`, `hexa:audio_url`,
`hexa:youtube_url`, `hexa:image`, `hexa:transcript language="<code>"` (when the episode has a `transcript` field),
`hexa:category`, `hexa:tag`, one `hexa:link type="<platform>"` per episode link, and one
`hexa:person role="guest|host" id="<profile ID>"` per guest and host.

Each `hexa:person`: `hexa:name`, `hexa:job_title`, `hexa:website`, `hexa:profile_url`, `hexa:short_bio`, `hexa:bio`,
`hexa:location`, `hexa:photo` and one `hexa:link type="<network>"` per public profile link.

A person's email, phone and address are never in the feed. The only email is the show's public press email, typed
in the tab for that purpose.
