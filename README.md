# E-Book Reader for Nextcloud (fork)

Fork of [SomeCatCode/nextcloud_ebook_reader](https://github.com/SomeCatCode/nextcloud_ebook_reader) by Felix Kurth, a Nextcloud app for reading, organising and editing e-books and comics (EPUB, MOBI, AZW3, FB2, CBZ, CBR, CB7, CBT).

This fork is maintained by [sangtd05](https://github.com/sangtd05). It adds releases built from `main`, a deployment script and self-update from the fork's GitHub releases. For the full documentation, see the [upstream README](https://github.com/SomeCatCode/nextcloud_ebook_reader#readme).

## Deploy to a Nextcloud container

Nextcloud in a container named `nextcloud`. The example uses podman; use docker instead if that is what the server runs. Requires Nextcloud 33–35, PHP 8.2+, and outbound HTTPS to `api.github.com` and `github.com`.

```sh
V=1.0.8
T=/tmp/ebookreader.tar.gz
D=/var/www/html/custom_apps/ebookreader
curl -fL -o $T https://github.com/sangtd05/nextreader/releases/download/v$V/ebookreader.tar.gz
curl -fL -o /tmp/SHA256SUMS.txt https://github.com/sangtd05/nextreader/releases/download/v$V/SHA256SUMS.txt
(cd /tmp && sha256sum -c SHA256SUMS.txt)
podman cp $T nextcloud:/tmp/ebookreader.tar.gz
podman exec nextcloud mkdir -p $D
podman exec nextcloud tar -xzf /tmp/ebookreader.tar.gz -C $D --strip-components=1
podman exec nextcloud chown -R www-data:www-data $D
podman exec nextcloud rm -f /tmp/ebookreader.tar.gz
podman exec -u www-data nextcloud php occ app:enable ebookreader
```

- Replace `V=1.0.8` with the release to install (see the releases page). The tarball is a plain copy of the app folder.
- For a clean overwrite of an existing install, delete everything in the app folder before extracting, then run `occ upgrade` instead of `occ app:enable`.
- Background jobs need cron for large libraries; see the upstream README. Optional 7-Zip/bsdtar enables server-side CBR and CB7 handling.
- Without a GitHub token the server may hit GitHub's 60 requests/hour limit while checking releases. Set a token with no scopes in Administration settings ▸ E-Book Reader, or run `podman exec -u www-data nextcloud php occ config:app:set ebookreader github_token --value='<token>'`.

## Update

E-Book Reader checks its own latest release from `sangtd05/nextreader` and can update itself:

```sh
podman exec -u www-data nextcloud php occ ebookreader:self-update --check
podman exec -u www-data nextcloud php occ ebookreader:self-update
```

In Administration settings ▸ E-Book Reader the "Update E-Book Reader" button does the same, and "Install new releases automatically" lets the daily background job update the app.

For a manual copy from a newer release, repeat the deploy commands with the new `V`, delete the old app folder contents, extract, and run `occ upgrade`.

## Deploy from a checkout

For development or a Nextcloud running directly on the machine:

```sh
deploy/install.sh --docker nextcloud          # Nextcloud in a container called "nextcloud"
deploy/install.sh --path /var/www/nextcloud   # or Nextcloud installed on this machine
```

## License

AGPL-3.0-or-later, see `LICENSE`. E-Book Reader is by Felix Kurth ([SomeCatCode](https://github.com/SomeCatCode)); this fork is maintained by [sangtd05](https://github.com/sangtd05).
