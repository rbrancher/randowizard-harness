# randowizard-harness

An experimental AI-SDLC harness around [randowizard](https://github.com/ctnadovich/randowizard),
the open-source PHP/CodeIgniter 4 application behind [randonneuring.org](https://randonneuring.org).

**This is an unofficial project.** It is not affiliated with or endorsed by randonneuring.org or
its author, Chris Nadovich. The application code is not in this repository. It lives in the clean fork
[rbrancher/randowizard](https://github.com/rbrancher/randowizard). Changes that prove useful are
offered upstream by a human, as ordinary pull requests.

This repository holds what surrounds the app: feature intents (`intents/`), the test suite (`tests/`),
CI and agent workflows (`.github/`), and agent prompts (`harness/`). See [harness/README.md](harness/README.md).

**Operating it:** [harness/OPERATING.md](harness/OPERATING.md) walks through every step from request to merged code, with a diagram.

## Run locally
With Docker (nothing else needed on the host):
```sh
bash harness/scripts/dev.sh setup   # build the PHP image, clone the fork into app/, composer install, stub config
bash harness/scripts/dev.sh test    # php -l + phpunit, same as CI
bash harness/scripts/dev.sh shell   # a shell in the PHP container
```
Or with PHP 8.2+ (`intl`, `mbstring`) and Composer installed:
```sh
bash harness/scripts/setup.sh && bash harness/scripts/lint.sh && vendor/bin/phpunit
```
`compose.yaml` also defines a MySQL 5.7 service (`dev.sh up`) for running the full site later. It starts
empty: the fork has no schema yet.

## License
AGPL-3.0-or-later, the same as randowizard. See [LICENSE](LICENSE).
