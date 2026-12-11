<!-- title: About -->
This website is test case for a software I’m developing for creating chant booklets. The code of which can be found on [GitHub](https://github.com/gregorio-project/gregobase).

All chant transcriptions are released under [CC0](https://creativecommons.org/publicdomain/zero/1.0/) (a.k.a. Public Domain) license.

**Software**

{{software}}

**Acknowledgements**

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
