# randowizard-harness

An experimental AI-SDLC harness around [randowizard](https://github.com/ctnadovich/randowizard),
the open-source PHP/CodeIgniter 4 application behind [randonneuring.org](https://randonneuring.org).

**This is an unofficial project.** It is not affiliated with or endorsed by randonneuring.org or
its author, Chris Nadovich. The application code is not in this repository. It lives in the clean fork
[rbrancher/randowizard](https://github.com/rbrancher/randowizard). Changes that prove useful are
offered upstream by a human, as ordinary pull requests.

This repository holds what surrounds the app: feature intents (`intents/`), the test suite (`tests/`),
CI and agent workflows (`.github/`), and agent prompts (`harness/`). See [harness/README.md](harness/README.md).

## Run locally
Requires PHP 8.2+ with `intl` and `mbstring`, and Composer.
```sh
bash harness/scripts/setup.sh   # clones the fork into app/, installs CodeIgniter, stubs config
bash harness/scripts/lint.sh
vendor/bin/phpunit
```

## License
AGPL-3.0-or-later, the same as randowizard. See [LICENSE](LICENSE).
