# Deploying to free PHP hosting

This guide uses **InfinityFree** (free, PHP 8 + MySQL, no ads on your site). Any host with a control panel, phpMyAdmin and FTP works the same way; only the menu names differ.

The site runs as a **demo**: sample rooms and bookings, demo sign-in accounts shown on the login page, simulated payments, and no emails sent.

## 1. Create the hosting account and database

1. Sign up at infinityfree.com and create a hosting account. Pick a free subdomain, e.g. `aureliagrand.infinityfreeapp.com`.
2. In the account's **Control Panel**, open **MySQL Databases** and create a database (e.g. `hotel`).
3. Note these four values (shown on the MySQL Databases page and in the client area's account details):

| Value | Looks like |
|---|---|
| MySQL hostname | `sql123.infinityfree.com` |
| Database name | `if0_12345678_hotel` |
| MySQL username | `if0_12345678` |
| MySQL password | your hosting account password |

4. Under **PHP version** (if your host offers the choice), select PHP 8.2 or newer.

## 2. Build the upload package (on your computer)

From the project folder, put your four values into this command:

```bash
C:/xampp/php/php.exe tools/build-deploy.php --base-url= --db-host=sql123.infinityfree.com --db-name=if0_12345678_hotel --db-user=if0_12345678 --db-pass="YOUR_PASSWORD"
```

It creates:

- `build/upload/`: the files to upload, including `config/config.local.php` with your database details in production mode.
- `build/aurelia-grand-upload.zip`: the same files zipped.
- `build/schema.sql`: the database to import.

`--base-url=` (empty) means the site is at the root of the domain. If you put it in a sub-folder such as `htdocs/hotel`, use `--base-url=/hotel`.

Use `--demo=0` to hide the demo accounts from the login page.

## 3. Import the database

1. In the Control Panel's MySQL Databases list, click **phpMyAdmin** next to your database.
2. Make sure your database is selected on the left, then open **Import**.
3. Choose `build/schema.sql` and click **Import** (or **Go**).
4. You should see 21 tables. `schema.sql` imports into the selected database; it never tries to create one, which free hosts don't allow.

## 4. Upload the files

Upload the **contents** of `build/upload/` into the `htdocs` folder. Upload the files themselves, not the `upload` folder.

- **FileZilla (recommended):** host `ftpupload.net`, port `21`, and the FTP username and password from your client area. Open `htdocs` on the right and drag everything from `build/upload/` into it.
- **Online file manager:** if it can extract archives, upload `aurelia-grand-upload.zip` into `htdocs` and extract it there. Otherwise use FTP; dragging 86 files one by one is slow.

Delete the host's placeholder files from `htdocs` (for example `index2.html`).

**Check that the `.htaccess` files were uploaded.** There is one in `htdocs` and others in `config/`, `lib/`, `includes/`, `storage/` and `assets/uploads/`. They block access to your database password and to uploaded scripts. In FileZilla, turn on *Server → Force showing hidden files* to see them.

## 5. Test the live site

Open your domain and check:

- The home page loads with photos, and **Search availability** shows rooms.
- `https://your-domain/config/config.local.php` shows **Page not found**. If it shows anything else, the `.htaccess` files are missing.
- Sign in with a demo account (listed under *Demo accounts* on the login page): the admin reaches the back office, and the guest can book a stay.

If you see "Something went wrong" on every page, the database details are wrong. Fix them in `htdocs/config/config.local.php` (edit it in the file manager), or rebuild and upload that one file.

## 6. Turn on HTTPS

1. In the client area, request a **free SSL certificate** for your domain and install it. Activation can take a few minutes to a few hours.
2. When `https://your-domain` loads, edit `htdocs/.htaccess` and remove the `#` from the five lines of the *Force HTTPS* block. Every visitor is then sent to the secure version.

Session cookies become HTTPS-only automatically once the site is served over HTTPS.

## Keeping the demo fresh

- Sample bookings are dated relative to the day you import the database (arrivals today, guests in house). After a few days the dashboard looks quieter. Re-import `schema.sql` in phpMyAdmin to reset everything, including any changes visitors made.
- The demo accounts are public, so anyone can sign in as the admin and change things. Re-import whenever you're about to show the site to someone.

## Limitations on free hosting

- **No emails:** free hosts block outgoing mail. Confirmations and password-reset links are only written to `storage/logs/mail.log`, which isn't web-readable. Visitors should use the demo accounts.
- **Payments are simulated.** No card data is requested or stored.
- Free plans have daily traffic limits and may suspend inactive or heavily used sites. Use paid hosting for a real hotel (see the README's limitations).

## Updating the site later

Run `tools/build-deploy.php` again with the same options and re-upload the changed files. Only re-import `schema.sql` if you want to reset the data, because importing replaces all tables.
