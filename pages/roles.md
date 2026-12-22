<!-- title: Roles -->
GregoBase is made by its users. Every account has one of three roles; each role has the rights of the ones before it.

**Contributor**: every account, as soon as it is registered.

* Add scores, and edit any score: GABC, fields, tags, sources and pages.
* Proofread scores, and report problems.
* Every change is in the history of the score, with its author and comment, and can be undone.

**Editor**: contributors trusted with the editorial decisions.

* Mark a score as a duplicate of another one (it then leaves the lists, and its page leads to the other one).
* Soft-delete a score (it then leaves the lists, and its page leads to the list of the scores).
* Mark a score as under copyright (its GABC and images are then no longer served).
* Refresh the checks of [data quality](data-quality) on the whole base, and mark the failure of one of its rules by a
  score as acceptable (until the score is changed).
* Add, edit and delete the sources (title, editor, dates, page labels, links to a facsimile); a source with scores
  can't be deleted.
* Add many scores at once ([batch upload](upload)), and use the write API (tokens on the account page).

**Administrator**: the people who run the site.

* Give or take back the editor and administrator roles, give a contributor access to the write API
  (for someone who runs scripts on the scores), and suspend an account (for vandalism or spam).
  Each change is recorded, with its reason when one is given.

To become an editor, ask on the [GregoBase forum](https://gregobase.discourse.group): an administrator gives the role.

### Administrators and editors

{{team}}
