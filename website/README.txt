NATIVE LANGUAGES DATABASE
Target address: https://youandmetech.com/native

How it is organized
  Tribe -> its languages -> people's own versions -> languages placed under them.
  Only languages Indigenous to the Americas and Hawaii, and creole or mixed languages that grew here. private/americas.php refuses
  European names. Basque-Amerindian Pidgin is hidden: Admin > Content can show it again.
  In the code and database, "branch" means an own version and "keeper" means a nation's manager.
  A language used by several tribes is stored once and linked to each, so shared words still line up.

Folders
  public/    what visitors see. On the server it is youandmetech.com/native.
  private/   settings, database code and starting lists. On the server it is native-private, NEXT TO the youandmetech.com
             folder and never inside it, so no web address reaches it.
  Colors for the whole site, waves included: public/assets/colors.css

Putting it online (IONOS)
  The certificate on youandmetech.com already covers this address. Passwords are typed here, so never open it without https.
  1. Have an empty MySQL or MariaDB database (MySQL 5.7+ or MariaDB 10.3+). The site needs PHP 8.1 or newer.
  2. Fill in private/config.php (made from private/config.example.php): the database details and a long setup key.
  3. On the server, put what is inside public/ in a new folder youandmetech.com/native.
     Put what is inside private/ in a new folder native-private at the top level, beside youandmetech.com.
     Change nothing else in youandmetech.com.
  4. Open https://youandmetech.com/native/setup.php, enter the setup key and create your admin profile.
  5. Delete setup.php from the server and empty setup_key in config.php.
  Never share config.php or put it on GitHub.

Trying everything first
  Sign in, turn on two-step sign-in from your profile (admins and nation representatives must have it), then open Admin.
  Admin > Overview lists what still needs fixing on the server.
  Admin > Practice makes a pretend nation with a manager, a helper, a member and a visitor. You can use the site as any of them.
  Visitors never see it, and one button removes it all.

Nations
  Admin > Invite a leader: after confirming the person with their government, fill in who was reached and pass on the link.
  The link works once, for 14 days, and only for the email address it was made for. The nation shows as confirmed when it is used.
  People can also ask by themselves. An admin approves the request and records who was reached at the government office.
  Look the office up in the government directories linked on the page, never in a request itself.
  Confirmation lasts one year. The nation's managers invite and remove its helpers and members.
  Everything a nation adds starts on "Only us". It can be changed to "Our members" or "Everyone", item by item.
  index.php?p=guide is a one-page guide to print. Site admins cannot open a nation's private items through the site.
  Whoever controls the server and database still can, so say so honestly to any nation that asks.

Keeping words right
  Anyone with a profile can suggest words for any shared language, one at a time or as a list. Every word must name a speaker or source.
  Nothing suggested shows until a second person approves it under Words to check. Nobody can approve a word they added or last changed.
  Checkers are site admins, people an admin adds in a language's Settings, and staff of a confirmed nation that uses the language.
  The names of who added and who checked a word come from their accounts and cannot be typed in.
  Anyone can report a mistake. The word is marked as questioned until a checker settles it.
  A person's own version is their own work and is marked as not checked. A nation's own word list is run by its managers and helpers.

Writing systems
  Words can be in any writing system. "Letters not on your keyboard" has buttons for accents and marks, syllabics, Cherokee and Osage.
  Search ignores accents and marks, so plain letters find a word too.

Starting languages and words (private/seed)
  directory.csv    tribes and the languages matched to them
  languages.json   1,330 languages from Glottolog 5.4, with 35,589 words written by sound in 915 of them from ASJP Database 21.
                   A few wider names, such as Zapotec, come from the tribes list and hold their languages under them.
  michif.json      27 Michif words from the Southern Michif database spreadsheet. They load as words to check, so visitors do not see them.

Recordings
  Files are kept in private/media, 2 GB for each nation and 500 MB for each file. Change this in config.php.
  Sound is about 1 MB a minute and video about 19 MB a minute.
  Back up both the database and private/media. Neither can be rebuilt.

FamilySearch
  Off until config.php has a key. The address to register with them is https://youandmetech.com/native/familysearch.php
  It shows a person their own tree, leaves out anyone living or not marked as deceased, and saves nothing.

Forgotten passwords and email
  "Forgot your password?" emails a link that works once, for one hour. Two-step sign-in is still asked for.
  Email goes out through the hosting account from noreply@youandmetech.com. Admin > Overview can send a test.
  To use another sender on the same domain, add 'mail_from' => 'name@youandmetech.com' to config.php.
  Someone who lost their phone and recovery codes: Admin > People > Lost phone, after confirming who they are.

Updating the site
  Upload the changed files over the old ones, but never config.php. The database updates itself on the first visit.
  Admin > Overview says whether that worked.

Not built yet
  Confirming email addresses when somebody joins without an invitation.

Credits
  Glottolog 5.4 and ASJP Database 21, both CC BY 4.0. Keep the credit in the footer and the Sources page, which also lists what was changed.
  Which language goes with which tribe is a starting point, and many matches still need checking.
