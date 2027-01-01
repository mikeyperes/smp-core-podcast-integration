# Press-release syndication

The source and distributor use the same RSS, deletion and author formats in `src/PressReleaseSyndication/`.

- `FeedProtocol` declares the outlet feed name, publication query parameter, and version. It writes RSS item XML and reads the established WordPress RSS fields and extensions. The distributor decides which source and image hosts are trusted, resolves its stored post identities, and applies its content and publishing policies.
- `DeletionProtocol` assembles and parses the JSON manifest and comma-separated or newline-separated legacy slugs. The source owns its deletion ledger. The distributor owns preview, matching and removal.
- `AuthorProtocol` publishes the profile and social URL format and reads and merges author responses. The source owns the profile and avatar lookup. The distributor owns its stored fallback, cache, and provisioning.
- `PodcastProtocol` holds how a podcast site asks the wire to turn its episodes into press releases. The podcast site calls `send()`. The wire checks the request with `request()`, reads the site's private press feed with the key it sent (`prove()`), and replies with `answer()`: `waiting`, `approved`, `connected` or `declined`. The wire owns the decision, the podcast site owns its feed key.

The feed reader preserves the historical whitespace repair for adjacent namespace declarations. Route names and endpoint response formats remain the same so older sources and distributors can coexist.
