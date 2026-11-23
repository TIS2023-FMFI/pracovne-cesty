\documentclass[10pt,a4paper]{article}

\usepackage[utf8]{inputenc}
\usepackage[T1]{fontenc}
\usepackage{geometry}
\usepackage{array}
\usepackage{longtable}

\geometry{a4paper,left=20mm,right=20mm,top=18mm,bottom=18mm}
\setlength\parindent{0pt}
\renewcommand{\familydefault}{cmr}
\renewcommand{\arraystretch}{1.25}
\newcolumntype{L}[1]{>{\raggedright\arraybackslash}p{#1}}

\begin{document}

{\Large\bfseries Formulár cesty} \hfill @latex($universityName), @latex($facultyName)

\vspace{0.5em}
Vytlačené @latex($printedAt) z aktuálnych údajov v aplikácii Pracovné cesty.

@foreach($sections as $title => $rows)
\vspace{0.8em}
{\large\bfseries @latex($title)}

% longtable breaks a long section (a long conclusion, many receipts) across pages
\begin{longtable}{|L{0.28\linewidth}|L{0.64\linewidth}|}
\hline
@foreach($rows as $label => $value)
@latex($label) & @latex($value) \\ \hline
@endforeach
\end{longtable}
@endforeach

@foreach($longTexts as $title => $text)
\vspace{0.8em}
{\large\bfseries @latex($title)}

\vspace{0.3em}
@latex($text)

@endforeach

\end{document}
