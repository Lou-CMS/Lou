<?php

declare(strict_types=1);

namespace Lou\Plugin\ScheduledBackups;

use Lou\Plugin\AdminContext;
use Lou\Plugin\Context;
use Lou\Plugin\Registry;

/**
 * Scheduled backups: a backup every day, week or month, kept on this server and, if wanted, copied to other places
 * (FTP, SFTP, S3, WebDAV, Dropbox, Google Drive). A cron job runs it; where there is none, using the admin does.
 */
final class Plugin implements \Lou\Plugin\Plugin
{
    public function register(Registry $r): void
    {
        $r->adminRoute('GET', 'scheduled-backups', AdminPages::class, 'admin');
        $r->adminRoute('POST', 'scheduled-backups', AdminPages::class, 'admin');
        $r->adminRoute('POST', 'scheduled-backups-run', AdminPages::class, 'admin');
        $r->adminRoute('GET', 'backup-place', AdminPages::class, 'admin');
        $r->adminRoute('POST', 'backup-place', AdminPages::class, 'admin');
        $r->adminRoute('POST', 'backup-place-test', AdminPages::class, 'admin');
        $r->adminRoute('POST', 'backup-place-trust', AdminPages::class, 'admin');
        $r->adminRoute('POST', 'backup-place-connect', AdminPages::class, 'admin');
        $r->adminRoute('POST', 'backup-place-remove', AdminPages::class, 'admin');
        if (method_exists($r, 'submenuItem')) {
            $r->submenuItem('backups', 'scheduled-backups', 'Scheduled backups', 'admin', ['backup-place']);
        } else {   // Lou up to 0.17.0
            $r->menuItem('scheduled-backups', 'Scheduled backups', 'archive', 'admin', ['backup-place']);
        }
        if (method_exists($r, 'afterResponse')) {   // Lou up to 0.17.0 has only the cron job
            $r->afterResponse(static function (Context $c): void {
                $runner = new Runner($c);
                if ($runner->hasWork()) {
                    self::allowTime();
                    $runner->run();
                }
            });
        }
        $r->dashboard(static fn (AdminContext $a): array => \Lou\Admin\Users::atLeast($a->role(), 'admin') ? AdminPages::dashboard($a) : []);
        $r->cli('scheduled-backups', 'scheduled-backups run [--now]  Make the backup that is due and send copies (for cron)', static function (Context $c, array $args): int {
            if (($args[0] ?? '') !== 'run') {
                echo "Usage: php lou scheduled-backups run [--now]\n";
                return 1;
            }
            // quiet when there was nothing to do: cron emails whatever is printed
            $file = (new Runner($c))->run(in_array('--now', $args, true), true, !in_array('--now', $args, true));
            if ($file !== null) {
                echo 'Backup written: ' . $file . "\n";
            }
            return 0;
        });
    }

    /** A backup and its uploads may take longer than a page. */
    public static function allowTime(): void
    {
        if (function_exists('set_time_limit')) {   // some hosts block it
            @set_time_limit(0);
        }
        if (function_exists('ignore_user_abort')) {
            ignore_user_abort(true);
        }
    }
}
