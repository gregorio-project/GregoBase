# Gregobase

### Prerequisites
* A working installation of [WordPress](https://wordpress.org/) (used for user management only).
  WordPress 6.9 or later is needed with PHP 8.5.
* PHP 8.x with the `mysqli` and `mbstring` extensions, and `exec()` allowed
* MariaDB or MySQL
* Score rendering (`chant_img.php`):
  * [gregorio](https://gregorio-project.github.io/) and GregorioTeX, both of the same version
  * [LuaLaTeX](https://www.tug.org/texlive/) with the packages `geometry`, `fullpage`, `multicol`, `paracol`,
    `Tabbing`, `longtable`, `zref`, `babel` (Latin) and `fontspec`, and the Libertinus Serif font
  * [PDFCrop](https://ctan.org/pkg/pdfcrop)
  * [MuPDF](https://mupdf.com/) (`mutool`), for the PNG and SVG files
  * [Ghostscript](https://www.ghostscript.com/), for the EPS files and for PDFCrop

On Ubuntu 26.04 these come with:

    sudo apt install php8.5-mysql php8.5-mbstring \
        texlive-luatex texlive-latex-extra texlive-music texlive-lang-european \
        texlive-fonts-extra texlive-extra-utils fonts-lmodern mupdf-tools ghostscript

### Install
* Copy all GregoBase files into the WordPress directory
* Make sure directories `temp`, `scores`, `scores/pdf`, `scores/png`, `scores/svg` and `scores/eps` are writeable by the server
* Make sure the user running PHP can write the LuaTeX font cache
  (`kpsewhich -var-value TEXMFVAR`, run as that user, gives its location).
  Otherwise LuaLaTeX can't load any font and the scores are rendered as empty staves.
* Set your database connection data in `include/db.php`
* Import `gregobase_structure.sql` into your db
* Add an item to your menu linking to`your_wordpress_install/scores.php` or access it directly

If you want to have a local copy of http://gregobase.selapa.net

* Import `gregobase_online.sql` into your db (of course the user data aren't in that file so you won't see who made the changes)

### Upgrading an existing database
The version of gregorio used to render each score is stored in `gregobase_chants.gregorio_version`
(`NULL` for scores rendered before it was recorded). Add the column with:

    ALTER TABLE gregobase_chants ADD `gregorio_version` varchar(32) COLLATE utf8_unicode_ci DEFAULT NULL;

The chant page shows this version under the score and, to logged-in users, offers to render it again when it differs
from the current version: the one used by the latest rendering, stored in `scores/gregorio_version`
(see `include/gregorio.php`).

### Read-only mode
Create a file named `READONLY` next to `scores.php` to switch GregoBase to read-only, and delete it to switch back.
See `include/readonly.php`.

### Limitations
* There's no interface for sources edition yet so you need to add them directly into the database
