#!/usr/bin/env bash
# ******************************************************
# * Progetto:    Gestione Associazione - connettore WordPress
# * Autore:      Bartolomeo Santoro aka IZ0BEC
# * Email:       info@iz0bec.info
# * Descrizione: Crea lo zip installabile del plugin da un tag (cartella gestione-associazione/,
# *              senza i file segnati export-ignore) e controlla che la versione coincida.
# *              Uso: scripts/crea-zip.sh vX.Y.Z
# * Licenza:     CC0 1.0 Universal (pubblico dominio)
# * SPDX-License-Identifier: CC0-1.0
# ******************************************************
set -euo pipefail
cd "$(dirname "$0")/.."
tag="${1:?uso: scripts/crea-zip.sh vX.Y.Z}"
versione="${tag#v}"
git rev-parse -q --verify "refs/tags/$tag" >/dev/null || { echo "tag $tag inesistente" >&2; exit 1; }
controlla() { git show "$tag:$1" | grep $2 -q -- "$3" || { echo "versione $versione non trovata in $1" >&2; exit 1; }; }
controlla gestione-associazione.php -E "^ \* Version: +$versione\$"
controlla gestione-associazione.php -F "define( 'GA_VERSIONE', '$versione' );"
controlla readme.txt -E "^Stable tag: $versione\$"
mkdir -p dist
zip="dist/gestione-associazione-$versione.zip"
rm -f "$zip"
git archive --format=zip --prefix=gestione-associazione/ -o "$zip" "$tag"
echo "$zip"
unzip -l "$zip" | tail -1
