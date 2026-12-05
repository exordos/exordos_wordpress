<!--
Copyright 2026 Exordos marketplace contributors.
Licensed under the Apache License, Version 2.0.
-->

# Exordos WordPress

Exordos element wrapper for WordPress.

- Element name: `wordpress`
- Element version: `7.1.4`
- Upstream archive: `https://github.com/WordPress/WordPress/archive/refs/tags/7.1.4.tar.gz`

The pinned source and Elementizer build plan are recorded in
`exordos/elementizer.json`. The repository contains the Exordos wrapping;
the build fetches the upstream application source.

## Build locally

Run from the repository root with the Exordos CLI and a public SSH key:

```sh
exordos build -i ~/.ssh/id_rsa.pub -f
```

The generated artifacts go under `output/`. The `-f` option rebuilds existing
output.

## Versioning and releases

The Exordos CLI derives the element version from Git. A release tag on `HEAD`
sets the build version; without a tag, the CLI generates a development version.
For a release, tag the intended commit with the element version (`7.1.4`)
and push that tag. The tag is the Exordos element version; the upstream source
tag may use a different prefix or format.

## GitHub Actions

`.github/workflows/exordos-element.yml` uses the shared Exordos CI workflow.
It runs on pushes to branches other than `master`, on tags, and by manual
dispatch. Tag builds are marked as `latest`. Configure the repository secret
`PUSH_CFG` for publishing.
