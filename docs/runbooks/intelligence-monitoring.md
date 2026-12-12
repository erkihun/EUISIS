# Restore incident monitoring

An empty incident list is not a health check. Error fingerprints are recorded
by requests, but incidents require `intelligence:collect --detect` to run.
The incidents page reports the last scheduled collection and refreshes every
30 seconds. A manager can use **Scan now** to collect and evaluate current
signals; this does not fabricate a scheduler heartbeat or enable telemetry.

On the application server, confirm Platform Telemetry is enabled in System
Settings → Intelligence. Run from the deployed application directory:

```sh
php artisan schedule:list
php artisan intelligence:collect --detect
```

Check the output for failed probes/rules and resolve their logged errors.
Configure the hosting scheduler/cron to run Laravel's scheduler every minute
using the site's PHP executable and application account:

```cron
* * * * * cd /absolute/path/to/application && /absolute/path/to/php artisan schedule:run >> /absolute/path/to/application/storage/logs/scheduler.log 2>&1
```

Replace the paths with the actual deployment paths. The existing Laravel
schedule runs collection and detection every five minutes. Verify that the
last scheduled collection advances after five minutes. A manual scan alone
does not restore unattended monitoring.

Detection thresholds still apply: isolated errors are not automatically
incidents. Apache/Nginx asset 404s that never reach PHP are not collected by
the application's request middleware; inspect the web-server logs for those.
