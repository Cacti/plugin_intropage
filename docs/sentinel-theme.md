# Sentinel theme validation

Sentinel is a dark navy Cacti theme. `css/sentinel.css` gives intropage
panels its card surfaces: navy panels with a rounded border, a neutral header
with a 3px status bar in the panel's alarm colour, and status markers taken
from the theme's severity tokens.

## Seeded browser E2E fixture

The screenshots render the actual plugin and core Sentinel stylesheets with
synthetic devices, ping times, poller totals, and warning/error messages.
They do not show a live Cacti installation or production monitoring data.

![Sentinel dashboard with populated response times and alert panels](../tests/images/sentinel-theme-dashboard.png)

The E2E test opens and closes the real jQuery UI details dialog and checks
that its alert data is visible.

![Sentinel details dialog with synthetic warning and error messages](../tests/images/sentinel-theme-status.png)

## Network Command panels

`tests/e2e/command-panels.spec.cjs` styles the output of the real Network
Command panel functions, which `tests/unit/intropage_command_fixture_test.php`
writes to `tests/fixtures/Ui/command-panels.html`. It checks text contrast of
at least 4.5:1, a distinct colour for each severity on map pins, arcs and
sparklines, the sparkline height, the 5:2 shape of the world and country maps,
and that a country map draws the chosen country and its neighbours. On
Sentinel it also checks that pins and header bars take the theme's severity
colours.

![Network Command panels in the Sentinel theme](../tests/images/sentinel-theme-command.png)

## Reproduce

Use the setup in [Cacti theme validation](cacti-theme.md). With `CACTI_ROOT`
pointing to an adjacent core checkout that includes the Sentinel theme, run
from the plugin root:

```sh
NODE_PATH="$CACTI_ROOT/tests/e2e/node_modules" mise exec node@22 -- node \
  "$CACTI_ROOT/tests/e2e/node_modules/@playwright/test/cli.js" test \
  --config tests/e2e/playwright.config.cjs --grep sentinel
```

The Sentinel tests are skipped when the core checkout has no Sentinel theme.
Set `UPDATE_THEME_SCREENSHOTS=1` to regenerate the screenshots, and
`UPDATE_COMMAND_FIXTURE=1` on a Pest run to regenerate the panel fixture after
changing panel markup.
