This project is a monorepo.

- The old Craft CMS app (which is being migrated away from) lives in the `craft-cms` directory
- The new front-end app, which is Next JS, lives in the `web` directory
- Theres a new PHP back-end/api app that lives in the `api` directory.
- The `docker` directory contains local dev and production (swarm) Docker configuration
- The `.github` directory contains the github CI workflows that build and deploy the app
- This app has local dev scripting through the `dev` file. The primary app for the dev scripting lives in `devCliSrc`

Under most circumstances, you will not need to modify or create files in the root of this monorepo, but will be working in the sub-project applications.

## Dependency updates

- Install or update `web` packages inside the container with `./dev docker:container:web-node pnpm ...`. `web/node_modules` is linked to the container's pnpm store, so running pnpm on the host fails.
- CKEditor 5 (`ckeditor5` and `@ckeditor/ckeditor5-react` in `web`) is used under the free `licenseKey: 'GPL'`. CKEditor publishes paid Long-term Support (LTS) releases that reject the GPL key with `license-key-lts-not-allowed`, which leaves the admin rich text editor unusable. For example, every v47.7.x release is LTS-only. Never update to a version npm tags `lts-v*` (check with `pnpm view ckeditor5 dist-tags`); update to the `latest` tag instead, and bump `@ckeditor/ckeditor5-react` to the version whose `ckeditor5` peer range matches. A newer patch on an older major line can be an LTS release, so check the dist-tags even for patch updates.
