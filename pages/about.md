<!-- title: About -->
**GregoBase** is a community database of Gregorian chant scores. Cantors, choir directors, parishes and religious communities use it to find chants and to print them or put them in their own booklets; developers and researchers use its data in their own programs and studies.

Each score is written in [GABC](gabc), the text format of [Gregorio](https://gregorio-project.github.io/), and can be downloaded as GABC, PDF, PNG, SVG or EPS. Most transcriptions come from the books of Solesmes and the Vatican edition (Graduale, Antiphonale, Liber Usualis and many others), with their source and page. There are also chants restored from manuscripts, adaptations in other languages and new compositions.

**Made by its users**

Every score was typed in by a volunteer. Anyone with an account can [add a score](chant/new), correct a mistake or mark a score as proofread, and every change is kept in the history of the score, so that it can be undone. See [Participate](participate) to get started, the [reported problems](pleasefix) for scores waiting for a fix, and the [forum](https://gregobase.discourse.group) for questions, requests for new sources and discussions about the database.

**Open data**

All transcriptions are in the public domain ([CC0](https://creativecommons.org/publicdomain/zero/1.0/)): they can be copied, modified, printed and published freely, without asking anyone. The whole database can be [downloaded](downloads), updated every night, and a read-only [API](api/) serves the chants, sources and tags to other programs. Other projects, such as [GregoBaseCorpus](https://github.com/bacor/gregobasecorpus) for research on chant or [gregoplus](https://github.com/igneus/gregoplus), already build on these data.

The code of the site is free software ([MIT license](https://github.com/gregorio-project/gregobase/blob/master/LICENSE)), on [GitHub](https://github.com/gregorio-project/gregobase).

**History**

GregoBase was started by Olivier Berten, who took part in the development of Gregorio, as a visual counterpart of the GABC files of the [Caecilia project](http://www.caecilia-project.org/) and as a test case for a program creating chant booklets. Thanks to its contributors, it has grown into a collection of about 20,000 chants, used weekly by singers around the world.

For several years, [Matthias Bry](https://github.com/xmarteo) has maintained the database and led its community. In 2026, after many years of dormancy, the development of the site resumed on his initiative, with the help of [Claude](https://claude.ai), Anthropic's AI assistant.

The site is run by its [administrators and editors](roles).

**Software**

{{software}}

**Acknowledgements**

* Elie Roux for creating [Gregorio](https://gregorio-project.github.io/), the software that renders all the scores of GregoBase.
* [Andrew Hinkley](http://www.caecilia-project.org/) for his amazing work of typesetting most of the Graduale Romanum (1908 and 1961) as well as the Liber Usualis in [GABC](https://gregorio-project.github.io/gabc/) format.
* The [Church Music Association](https://musicasacra.com/) of America for offering many chant sources.
* The [Solesmes Abbey](https://www.solesmes.com/) for reviving and making accessible that repertoire.

The monks image in the header comes from a 15<sup>th</sup> century [olivetan gradual](https://brbl-zoom.library.yale.edu/viewer/16037198).

**TeX preamble**

```tex
% !TEX TS-program = lualatex
% !TEX encoding = UTF-8
\documentclass[12pt]{article}
\usepackage{geometry}
\geometry{paperwidth=16cm,paperheight=600cm}
\usepackage{gregoriotex}
\usepackage{fullpage}
\usepackage{multicol}
\usepackage{paracol}
\usepackage{Tabbing}
\usepackage{longtable}
\usepackage[savepos]{zref}
\let\grelocalleftbox\localleftbox
\let\grelocalrightbox\localrightbox
\usepackage[latin]{babel}
\usepackage{fontspec}
\defaultfontfeatures{Ligatures=TeX}
\setmainfont{Libertinus Serif}
\pagestyle{empty}
\begin{document}
\newcommand{\red}[1]{\textcolor{red}{#1}}
\newcommand{\black}[1]{\textcolor{black}{#1}}
\setlength{\parindent}{0pt}
\gresetbracerendering{font}
```
