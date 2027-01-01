# What this plugin owns

Podcasts: episodes, seasons, feeds, players and their schema.

- `namespace SMP\Podcast`: its own code.
- `smp-podcast/v1`: its own REST address.
- `podcast_season`: the season of an episode.

## How to call it

- Call `SMP\Podcast\Frontend\EpisodeData`: the details of one episode.
- Call `SMP\Podcast\Settings\PlaybackSettings`: how episodes play.
- Call `SMP\Podcast\Settings\PodcastSettings`: the show's own settings.
