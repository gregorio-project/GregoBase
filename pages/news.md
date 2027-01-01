<!-- title: News -->
**GregoBase** is a database of Gregorian chant scores, edited by its community: browse the [scores](scores), download them in GABC, PDF, PNG, SVG or EPS, and [participate](participate) by adding or proofreading scores. All transcriptions are in the public domain ([CC0](https://creativecommons.org/publicdomain/zero/1.0/)).

Discussions take place on the [GregoBase forum](https://gregobase.discourse.group), and the code is on [GitHub](https://github.com/gregorio-project/gregobase).

### January 2, 2027: advanced search, and the look of the first word

The new [advanced search](search) looks for a text in any field of the chants, in their lyrics, sources and tags, and combines the criteria with AND, OR and parentheses. You can also search by melody, in order to find scores that match a melodic pattern independently of the clef in which they are written.

The appearance of the **first word** of a chant now has its own field: "Solesmes style" (D**O**minus, D**UM**), one uppercase letter after the initial, whole first word in capitals or small capitals. Contributors type the word in lower case, and the style is applied to the score and to the GABC file. Nearly 11,000 scores have been converted. To download all your scores in your preferred style, choose it in the GABC options, and save it in your [account](account#gabc-options).

Also new:

* you can go from the page of a chant to the images of its source using the new "Show in context" link;
* the usages are sorted into Mass, Office and other uses on the [scores](scores) page;
* a few new checks have been added to the [data quality](data-quality) system.

### December 18, 2026: GABC downloads to your liking

The GABC file of a chant can now be downloaded with options, from the "GABC with options" form of its page:

* **spelling**, for the chants in Latin: I or J, U or V, æ and œ or ae and oe, with or without the accents;
* **without the neumes**: the square notes only, for the scores that also have neumes (nabc);
* **without the forced heights** of the episemata (`[oh:h]`, `[uh:l]`…), to let gregorio place them;
* **without the rhythmic signs**: no dots or episemata, as in the Vatican edition.

Only the options that change something in the score are shown. Once logged in, you can save your usual choices in your [account](account#gabc-options): they are then preselected on every chant.

Also new: the language of each chant (one or two for the bilingual books), with a list of the chants [by language](scores); two new usages, *Lectio* and *Versus*; and the scores in Chinese, Japanese and Korean are rendered with the right characters. The [data quality](data-quality) page lists the scores that don't follow the rules of the database (incipit, usage, accidentals…): a good place to start proofreading.

### December 13, 2026: open data

The whole database can now be downloaded, updated every night: all the GABC files in ZIP archives (by source, by usage, or one source or usage at a time), and a dump in SQL and JSON. A read-only [API](api/) serves the chants, sources and tags to other programs. See [Open data](downloads).

The GABC files are also more complete: their headers have the same annotations as the scores on the site (usage, mode and differentia), the book and page, and `nabc-lines` for the scores with neumes. The verses of the hymns stored in several parts are back in the scores and the downloads, and a "view" link shows a GABC file in the browser.

### December 12, 2026: a new home for accounts

GregoBase no longer runs on WordPress. Accounts of contributors were kept with their password: just log in again. Registration is open again, with a confirmation by e-mail. The former blog and its comments are closed: questions, requests for new sources and discussions are welcome on the [forum](https://gregobase.discourse.group).
