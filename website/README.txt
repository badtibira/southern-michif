NATIVE LANGUAGES DATABASE
Target address: https://native.youandmetech.com

How it is organized
  Tribe -> its languages -> members' branches -> languages placed under a branch.
  A language used by several tribes is stored once and linked to each, so shared words still line up.

Folders
  public/    what visitors see. The subdomain must point here.
  private/   settings, database code and starting lists. It must never be the subdomain's folder.
  Colors for the whole site, waves included: public/assets/colors.css

Putting it online (IONOS)
  1. Create the subdomain native.youandmetech.com and turn on SSL for it. People type passwords here, so do not open it without https.
  2. Create a MySQL or MariaDB database (MySQL 5.7+ or MariaDB 10.3+). The site needs PHP 8.1 or newer.
  3. Copy private/config.example.php to private/config.php. Fill in the database details and make up a long setup key.
  4. Upload the native folder, keeping public and private side by side. Point the subdomain at native/public.
  5. Open https://native.youandmetech.com/setup.php, enter the setup key and create your admin profile.
  6. Delete setup.php from the server.
  Never share config.php or put it on GitHub.

Trying everything first
  Sign in, turn on two-step sign-in from your profile (admins and nation representatives must have it), then open Admin.
  Admin > Overview lists what still needs fixing on the server.
  Admin > Practice makes a pretend nation with a keeper, a helper, a member and a visitor. You can use the site as any of them.
  Visitors never see it, and one button removes it all.

Nations
  A nation shows as confirmed only after an admin approves a request and records who was reached at its government office.
  Look the office up in the government directories linked on the request, not in the request itself.
  Confirmation lasts one year. The nation's keeper invites and removes its own members and helpers.
  Culture items and places start private. Site admins cannot open a nation's private items through the site.
  Whoever controls the server and database still can, so say so honestly to any nation that asks.

Recordings
  Files are kept in private/media, 2 GB for each nation and 500 MB for each file. Change this in config.php.
  Sound is about 1 MB a minute and video about 19 MB a minute.
  Back up both the database and private/media. Neither can be rebuilt.

FamilySearch
  Off until config.php has a key. The address to register with them is https://native.youandmetech.com/familysearch.php
  It shows a person their own tree, leaves out anyone living or not marked as deceased, and saves nothing.

Not built yet
  Password reset by email (an admin can set a new password from the Admin page) and confirming email addresses.

Credits
  Language names, codes and families: Glottolog, CC BY 4.0. Keep the credit in the footer.
  Which language goes with which tribe is a starting point, and many matches still need checking.

Left out of the public copy
  public/assets/oona.min.css and curves.js come from a purchased site theme that may not be shared here.
  logo.png and favicon.png are the owner's logo. The site runs without these four files, with a plainer look and no moving waves.
