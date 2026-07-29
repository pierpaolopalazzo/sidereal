#!/usr/bin/env bash
# Compila i due PDF bilingue (IT + EN) dal sorgente unico manual.tex.
# Richiede pdflatex (MiKTeX o TeX Live). Due passate per indice/segnalibri/numeri di pagina.
set -e
cd "$(dirname "$0")"
for L in it en; do
  for pass in 1 2; do
    pdflatex -interaction=nonstopmode -jobname="manuale-$L" "\\def\\lang{$L}\\input{manual.tex}" >/dev/null
  done
done
rm -f manuale-*.aux manuale-*.log manuale-*.out manuale-*.toc
echo "Fatto: manuale-it.pdf, manuale-en.pdf"
