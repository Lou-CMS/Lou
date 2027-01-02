# Command line

Everything here can also be done in the admin, except where it says so. Run the commands in Lou’s folder. Some hosts need the full path to PHP, and `php lou help` lists every option.

## Every day

| Command | What it does |
| --- | --- |
| `php lou build` | Builds the live site again |
| `php lou serve` | Builds a preview and shows it on `http://localhost:8000` |
| `php lou check` | Checks PHP, extensions, folders and settings |
| `php lou problems` | Lists what Site health has found |
| `php lou version` | Shows the version |

## Backups and updates

| Command | What it does |
| --- | --- |
| `php lou backup` | Makes a backup in `var/backups/` |
| `php lou restore FILE` | Restores one, live at once. The current state is backed up first |
| `php lou backup cleanup --keep=10` | Lists old backups, and deletes them with `--yes` |
| `php lou update` | Installs the latest release and rebuilds |
| `php lou update --zip=FILE --major` | Installs a downloaded release, also when it is a new major version |
| `php lou migrate` | Turns an older site’s `config.php` into `config.json`. Updates do this by themselves |
| `php lou update --back` | Goes back to the version before the last update and rebuilds |

## People and access

| Command | What it does |
| --- | --- |
| `php lou user list` | Lists the users |
| `php lou user add NAME --role=admin` | Adds a user and asks for a password |
| `php lou user invite NAME --email=…` | Prints a link to choose a password |
| `php lou user 2fa-reset NAME` | Turns off two-step login for someone who lost their phone |
| `php lou admin-url` | Prints the admin’s secret address. `--new` makes another |
| `php lou protection unblock` | Ends every login pause |

## Assistants

| Command | What it does |
| --- | --- |
| `php lou mcp on --for=2h` | Lets assistants connect for two hours |
| `php lou mcp off` | Switches the connection off |
| `php lou token add NAME` | Makes a token for an app that can’t sign in |

## Forms

These come with the Forms plugin.

| Command | What it does |
| --- | --- |
| `php lou submissions --form=ID` | Prints the messages as CSV |
| `php lou retry` | Sends failed emails and newsletter sign-ups again |

## For developers

Only on the command line.

| Command | What it does |
| --- | --- |
| `php lou export --out=site.zip` | The live site as plain files, for a host without PHP |
| `php lou deploy DIR` | Copies Lou from a Git clone into a site. See [Deploy with Git](deploy-cpanel.md) |
| `php lou maintenance on --minutes=30` | Takes the site down for visitors for a while (also in the admin) |

Add `--root=DIR` to any command to use it on another install.
