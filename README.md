### Referee Scheduler -- Section 1

1. Summary

  The Referee Scheduler provides assigning functionality used by AYSO Section 1 to schedule referees to program events.
  Area Referee Administrators or their designees are provided a login to select games, assign games or print the schedule.

2. Technology

  Symfony 7.4 (PHP 8.4+), Doctrine DBAL for the MySQL database, Twig templates, PhpSpreadsheet for the Excel
  exports and the CSV schedule import. Converted from the Slim 3 application
  ([refsched-slim](https://github.com/rrone/refsched-slim)).

3. Configuration

  Defaults for the app settings live in `config/services.yaml`; machine specific values go in the git-ignored
  `.env.local` (production needs `APP_ENV=prod`, `APP_SECRET` and `DATABASE_URL`):

      APP_ENV=dev
      DATABASE_URL="mysql://USER:PASSWORD@127.0.0.1:3306/ayso1ref_services?serverVersion=8.4&charset=utf8mb4"
      APP_BANNER="<h1 class=\"banner\">Development Server</h1>"

  Other settings (override in `.env.local`): `APP_VERSION`, `SECTION_NAME`, `SECTION_TITLE`, `SECTION_HEADER`,
  `ASSIGNOR_NAME`, `ASSIGNOR_ROLE`, `ASSIGNOR_EMAIL`, `ISSUE_TRACKER_URL`. Uploaded schedules are kept in `var/uploads`.
  All tables are prefixed `rs_`.

4. Development

      composer install
      php bin/console debug:router      # list the pages
      php bin/phpunit                   # functional tests (read-only against the configured database)
      ./deploy.sh                       # build _services/rs

  The tests log on through an injected session, so they need no passwords and write no rows.

5. Pages

  `/` logon, `/greet` home, `/full` full schedule, `/sched` assignor schedule, `/refs` and `/editref` referee
  assignments, `/master` select assignors, `/editgame` edit matches, `/adm` administrator functions (password, assignors,
  schedule template export, schedule import, access log), `/fullexport` Excel export, `/fieldmap` PDF field map,
  `/info/{name}` referee information, `/sar/{portal}` section/area/region lookup, `/end` log off.
