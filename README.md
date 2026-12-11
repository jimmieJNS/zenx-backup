# zenX Backup

Files + database backups from Tools > Backup, stored outside the web root, with scheduling, retention, SHA256 sidecars, and background runs for large stores.

- **Version:** v1.0.0
- **Requires:** Zen Cart 2.2.0–2.2.2
- **Author:** zenX
- **Repository:** `JimmyJNS/zenx-backup` (to be created — see the setup checklist in the main zenx repo)

## Install

1. Download the latest release zip from this repo's [Releases](../../releases) page.
2. In Zen Cart admin go to **Tools > Plugin Manager**, click **Upload**, and upload the zip.
3. Find the plugin in the list and click **Install**, then **Enable** it.
4. Configure it as described in [INSTRUCTIONS.md](INSTRUCTIONS.md).

## What it does

Files + database backups from Tools > Backup, stored outside the web root, with scheduling, retention, SHA256 sidecars, and background runs for large stores.

Requires `mysqldump` and `tar`/`gzip` on the server; a cron job for scheduled backups.

Full step-by-step instructions — every setting, where it lives, and day-to-day use — are in **[INSTRUCTIONS.md](INSTRUCTIONS.md)**.

## Support

Please report problems by opening an **Issue** on this repo (once it is published). Include your Zen Cart version, the plugin version, and the steps to reproduce the problem.

## Contributing

Pull requests are welcome. Please keep changes focused, test them on a clean Zen Cart install, and update INSTRUCTIONS.md if a setting changes.

## License

**Proposed license: GNU General Public License v2.0** (the same licence Zen Cart itself uses) — see [LICENSE](LICENSE). This license has **not been confirmed yet**; it is the proposal for the project owner to confirm before the first public release.

