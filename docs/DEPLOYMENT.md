# Plugin Deployment Guide - Transcript Grade Report (`gradereport_transcript`)

**Updated:** 12/08/2026 (v1.0.47 deployed to production the same day)

This is a Moodle LMS plugin only. It is not part of cor4edu-sms (the Student Management System).

> The earlier guide for the Google Cloud demo server (moodle-vm-demo, project sms-edu-47,
> lms.cor4edu.us, Moodle 5.1 `/public` layout, deploy by `gcloud compute scp`) is kept in
> [archive/DEPLOYMENT_GCP_demo_2025-2026.md](archive/DEPLOYMENT_GCP_demo_2025-2026.md).
> It does not describe the production server below.

## Where it runs

| Item | Value |
|---|---|
| Site | Professional Career School Moodle, https://academy.edupcs.com |
| Host | HostGator VPS with cPanel/WHM |
| Moodle | 5.0.2+ (read 11/16/2026; re-check at Site administration > Notifications before each deploy) |
| Moodle root | `<cPanel home>/public_html/academy/` (Moodle 5.0: no `/public` folder) |
| Plugin folder | `<cPanel home>/public_html/academy/grade/report/transcript/` |
| Access | Through the hosting account's cPanel in a logged-in browser. This repository is public: no server address, account name, key or password is kept here (they are in the maintainer's private notes). |

When the site moves to Moodle 5.1 or later, the docroot moves to `/public` and the plugin folder becomes
`<cPanel home>/public_html/academy/public/grade/report/transcript/`.

## Repository

- Local: `C:\Users\c_clo\OneDrive\Personal\Coding\transcript`
- GitHub: https://github.com/CarCar47/moo-transcript (branch `master`)
- Every version is committed and pushed **before** it is deployed, so the server never runs code that is not in git.

## Deployment steps

1. **Build and check locally.** Bump `version.php` (`$plugin->version` YYYYMMDDXX and `$plugin->release`);
   a database change also gets a step in `db/upgrade.php` and the field in `db/install.xml`.
   Run `php -l` on every changed PHP file and render any PDF change before deploying.
2. **Commit and push** to `master` (message in a file, `git commit -F <file>`).
3. **Check the live version.** Site administration > Plugins > Plugins overview, search "transcript":
   note the version on the server before replacing it.
4. **Back up (required before every deploy).**
   - Plugin folder: cPanel > File Manager > `academy/grade/report/` > select `transcript` > Compress (Zip) >
     download the zip.
   - Plugin tables: cPanel > phpMyAdmin > the Moodle database > export the tables whose names end in
     `gradereport_transcript_*` (SQL). Moodle's own automated backups are off on this site, so this export
     is the database backup. On 12/08/2026 phpMyAdmin opened from a WHM-created cPanel session refused its
     temporary `cpses_` MySQL user ("Access denied"); the supported fallback is cPanel > Backup > Download a
     MySQL Database Backup (the whole database, about 1 GB on the server).
5. **Upload the changed files** in cPanel File Manager to the same paths under the plugin folder,
   overwriting the old files. `config.php` and `moodledata` are never touched.
   If the files are written through cPanel's UAPI (`Fileman/save_file_content`) from a browser script, send
   the body as `URLSearchParams` (application/x-www-form-urlencoded), never `FormData`: multipart form data
   turns every LF into CRLF. After any upload, compare each server file's SHA-256 with `git show <commit>:<file>`.
6. **Run the upgrade from the browser.** Site administration > Notifications shows the plugin's new version;
   click "Upgrade Moodle database now". Never run a CLI upgrade.
7. **Purge caches.** Site administration > Development > Purge caches > Purge all caches.
8. **Verify.** Generate an official and an unofficial transcript for a real student and read the PDF.

Maintenance mode is not needed for a plugin-only update.

## Rollback

Upload the backed-up plugin folder over the new one. If the upgrade changed tables, restore the exported
`gradereport_transcript_*` tables in phpMyAdmin, then set the plugin's version back with the backup's
`version.php` and purge caches.

## School settings that affect the PDF

Site administration > Grades > Academic Transcripts & CEU Certificates > Manage Schools > Edit:

- **Show Percentage Grade** (v1.0.45): "A (91%)" instead of "A".
- **Signer's Printed Name, Signer's Title, Signature Block Image** (v1.0.47, image rule v1.0.48): every
  official transcript for the school ends with a signature block and the date the PDF was generated. With an
  image, upload the school's COMPLETE signature block (signature, line, name and title, transparent PNG): it
  is printed as is and the name and title fields are not printed. Without an image, a blank line to sign by
  hand is printed with the name and title below it (shown only when a name is set).
