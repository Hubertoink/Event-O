# Security regression tests

These CLI integration tests create and delete fixtures in an **installed, disposable WordPress database**. They require an administrator and a site URL ending in `.invalid`; never use a production database. Role capabilities are initialized and remain in this disposable database. Mail is suppressed during the tests. The WordPress installation must also block external HTTP requests and cron.

Set `EVENT_O_TEST_WP_ROOT` to that WordPress directory, then run with PHP and its required database extensions:

```powershell
$env:EVENT_O_TEST_WP_ROOT = 'C:/path/to/disposable/wordpress'
php tests/security-regression.php
php tests/security-regression.php --download
php tests/security-regression.php --classic
php tests/security-regression.php --quick
```

The default run ends with the public iCal feed. `--download` ends with an individual password-authorized iCal download. Both exercise the shared permission, taxonomy, password, editor and recursion assertions first. Each prints the PHP/WordPress versions, number of checks and failing check names; failures return a nonzero exit code.

The two admin runs use WordPress `edit_post()` with classic and quick-edit form data. They check category, venue and organizer restrictions and the separation between event and ordinary post permissions. Run all four commands once with a block theme and once with a classic theme. Enable `WP_DEBUG` and `WP_DEBUG_LOG`, disable `WP_DEBUG_DISPLAY` and inspect the log after each run.

To exercise normal plugin registration, activate the plugin in this disposable installation and run the test script from its own `event-o/tests` directory. When testing a ZIP, copy the tests there separately. Loading a second checkout alongside the active plugin would declare functions twice.

The suite uses the actual WordPress REST controller with a selected test user, simulating the state after successful authentication. It does not test HTTP login, a browser UI, a production theme, or caches outside WordPress. Run against the deployed PHP versions and database engine before release.
