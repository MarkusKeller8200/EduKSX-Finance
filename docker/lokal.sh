#!/usr/bin/env bash
# EduKSX-Finance lokal in Docker: auschecken, mergen, Image bauen, Container «eduksx-finance» ersetzen.
# Windows: docker-lokal.bat (Git Bash). macOS und Linux direkt:
#
#   docker/lokal.sh              offene Branches zeigen, einen wählen, mit main zusammenführen, bauen, starten
#   docker/lokal.sh BRANCH       diesen Branch nehmen
#   docker/lokal.sh main         nur den Stand von main
#   docker/lokal.sh --ohne-pull  nichts holen und nichts mergen, den ausgecheckten Stand bauen und starten
#   docker/lokal.sh --nur-bauen  nur das Image des ausgecheckten Stands bauen, der Container läuft unverändert weiter
#
# Die letzten zwei stellen keine Rückfrage (Vertrag in docs/GITHUB-ABLAUF.md §6). Letzte Zeile nach dem Start:
# «Bereit: <Adresse> (Stand <Commit>)».
# Gemergt wird auf dem lokalen Branch «docker-lokal». Läuft der Container, fragt das Skript, ob der Merge nach main auf
# GitHub soll; ohne «j» bleibt GitHub unverändert.
# Daten liegen im Docker-Volume «eduksx-finance_storage» und bleiben erhalten. Schlägt das Bauen fehl, läuft der
# bisherige Container weiter. Nur für den eigenen Rechner.
# Ohne Repository daneben klont das Skript es zuerst in den Unterordner «EduKSX-Finance».
set -euo pipefail

REPO=https://github.com/MarkusKeller8200/EduKSX-Finance.git
CONTAINER=eduksx-finance
IMAGE=eduksx-finance:lokal
TESTBRANCH=docker-lokal
ERSTES_KONTO=admin@example.org
PASSWORT_DATEI=docker/einmalpasswort.txt

fehler() {
    printf '\n[Fehler] %s\n' "$*" >&2
    exit 1
}

wechseln() { # ins Repository, notfalls klonen
    local ort
    ort="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
    if git -C "$ort/.." remote get-url origin 2> /dev/null | grep -qi 'EduKSX-Finance'; then
        cd "$ort/.."
    else
        cd "$ort"
        [ -d EduKSX-Finance/.git ] || git clone "$REPO" EduKSX-Finance || fehler "Klonen fehlgeschlagen."
        cd EduKSX-Finance
    fi
    cd "$(git rev-parse --show-toplevel)"
}

waehlen() { # setzt BRANCH
    local offen=() b nr
    while IFS= read -r b; do
        case "$b" in origin | HEAD | main | dependabot/* | blueprint/*) ;; *) offen+=("$b") ;; esac
    done < <(git for-each-ref --no-merged origin/main --sort=-committerdate --format='%(refname:lstrip=3)' refs/remotes/origin)
    BRANCH=main
    [ ${#offen[@]} -gt 0 ] || return 0
    [ -t 0 ] || fehler "Es gibt offene Branches. Bitte einen angeben: docker/lokal.sh BRANCH (oder main)"
    echo
    echo "Welcher Branch soll mit main zusammengeführt werden?"
    for nr in "${!offen[@]}"; do
        echo "  $((nr + 1))  ${offen[$nr]}   ($(git log -1 --format='%cd, %s' --date=format:%d.%m.%Y "origin/${offen[$nr]}"))"
    done
    echo "  0  keiner, nur main"
    read -r -p "Nummer [1]: " nr
    nr="${nr:-1}"
    [[ "$nr" =~ ^[0-9]+$ ]] && [ "$nr" -le ${#offen[@]} ] || fehler "Ungültige Nummer: $nr"
    [ "$nr" -eq 0 ] || BRANCH="${offen[$((nr - 1))]}"
}

# «docker-lokal» wird neu angelegt. Eigene Commits, deren Inhalt nicht in main steht, bleiben unter neuem Namen erhalten
commits_sichern() {
    local name nr=1
    git rev-parse -q --verify "refs/heads/$TESTBRANCH" > /dev/null || return 0
    [ -n "$(git log --no-merges --format=%h "$TESTBRANCH" --not --remotes=origin)" ] || return 0
    # Nach einem Squash-Merge fehlen die Commits in main, ihr Inhalt nicht: Dann ändert ein Merge nichts an main
    if [ "$(git merge-tree --write-tree origin/main "$TESTBRANCH" 2> /dev/null)" = "$(git rev-parse 'origin/main^{tree}')" ]; then
        return 0
    fi
    name="$TESTBRANCH-$(date +%Y-%m-%d)"
    while git rev-parse -q --verify "refs/heads/$name" > /dev/null; do
        nr=$((nr + 1))
        name="$TESTBRANCH-$(date +%Y-%m-%d)-$nr"
    done
    git branch -m "$TESTBRANCH" "$name" || fehler "Der Branch «$TESTBRANCH» liess sich nicht umbenennen."
    echo "[Hinweis] Auf «$TESTBRANCH» lagen Commits, die nicht in main sind. Sie bleiben im Branch «$name» erhalten."
}

auschecken_und_mergen() { # [branch]
    echo "Neuesten Stand von GitHub holen …"
    git fetch --prune origin || fehler "GitHub nicht erreichbar oder kein Zugriff."
    if ! git diff --quiet HEAD; then
        git status --short --untracked-files=no
        fehler "Lokale Änderungen sind noch nicht committet. Committen, mit «git stash» beiseitelegen oder mit --ohne-pull bauen."
    fi
    BRANCH="${1:-}"
    [ -n "$BRANCH" ] || waehlen
    git rev-parse -q --verify "refs/remotes/origin/$BRANCH" > /dev/null || fehler "Den Branch «$BRANCH» gibt es auf GitHub nicht."

    commits_sichern
    git checkout --quiet --no-track -B "$TESTBRANCH" origin/main || fehler "Auschecken fehlgeschlagen."
    if [ "$BRANCH" != main ]; then
        git config user.email > /dev/null \
            || fehler "Git kennt noch keinen Namen. Einmalig setzen: git config --global user.name \"Vorname Name\" und git config --global user.email \"adresse\""
        echo "«$BRANCH» in main mergen …"
        if ! git merge --no-ff --no-edit -m "Merge $BRANCH" "origin/$BRANCH"; then
            git merge --abort 2> /dev/null || true
            fehler "Der Merge hat Konflikte und wurde zurückgenommen. Zuerst im Pull Request lösen. GitHub und Container sind unverändert."
        fi
    fi
    [ -f docker/compose.lokal.yaml ] || fehler "Dieser Stand enthält noch keine Docker-Dateien. Bitte den Arbeitsbranch wählen."
}

# Erstes Konto mit Einmalpasswort: Das Passwort steht nur in der Datei, nie in der Ausgabe oder im Protokoll
einmalpasswort() { # adresse
    local passwort offen
    if ! passwort="$(docker exec -u www-data "$CONTAINER" php artisan finance:benutzer "$ERSTES_KONTO" Administration --rolle=admin --erstes)"; then
        echo "[Hinweis] Das erste Konto liess sich nicht anlegen. Von Hand: docker exec -it -u www-data $CONTAINER php artisan finance:benutzer --help" >&2
        return 0
    fi
    if [ -n "$passwort" ]; then
        rm -f "$PASSWORT_DATEI"
        (
            umask 077
            printf '%s\n' \
                "EduKSX-Finance: erste Anmeldung" "" \
                "Adresse:        $1" "E-Mail:         $ERSTES_KONTO" "Einmalpasswort: $passwort" "" \
                "Bei der ersten Anmeldung ein eigenes Passwort setzen. Der nächste Lauf des Skripts löscht diese Datei." \
                > "$PASSWORT_DATEI"
        )
    elif [ -f "$PASSWORT_DATEI" ]; then
        # eigenes Passwort gesetzt: Datei wird nicht mehr gebraucht
        offen="$(docker exec -u www-data "$CONTAINER" sqlite3 storage/app/database/finance.sqlite \
            "select count(*) from users where email = '$ERSTES_KONTO' and one_time_password_at is not null")"
        [ "$offen" != 0 ] || rm -f "$PASSWORT_DATEI"
    fi
    if [ -f "$PASSWORT_DATEI" ]; then
        echo "Erste Anmeldung:       $(pwd -W 2>/dev/null || pwd)/$PASSWORT_DATEI"
    fi
}

bauen_und_starten() { # nur_bauen; setzt ADRESSE
    local nur_bauen="$1" projekt alt neu port
    echo "Stand: $(git log -1 --format='%h %s')"

    # Ein gleichnamiger Container von anderswo könnte Daten enthalten: nie selbst entfernen
    if [ "$nur_bauen" = nein ] \
        && projekt="$(docker container inspect -f '{{index .Config.Labels "com.docker.compose.project"}}' "$CONTAINER" 2> /dev/null)" \
        && [ "$projekt" != "$CONTAINER" ]; then
        fehler "Es gibt schon einen Container «$CONTAINER», den dieses Skript nicht angelegt hat. Zuerst anhalten und umbenennen: docker stop $CONTAINER, dann docker rename $CONTAINER $CONTAINER-alt"
    fi

    LOKAL_COMMIT=""
    # Link «Quellcode» nur auf einen Commit, den es auf GitHub gibt; bei einem Merge ist das der Branch
    if [ "$(git branch --show-current)" = "$TESTBRANCH" ] && git rev-parse -q --verify 'HEAD^2' > /dev/null; then
        LOKAL_COMMIT="$(git rev-parse 'HEAD^2')"
    elif [ -n "$(git branch -r --contains HEAD)" ]; then
        LOKAL_COMMIT="$(git rev-parse HEAD)"
    fi
    export LOKAL_COMMIT
    local compose=(docker compose -f docker/compose.lokal.yaml)

    echo "Image bauen (beim ersten Mal einige Minuten) …"
    alt="$(docker image inspect -f '{{.Id}}' "$IMAGE" 2> /dev/null || true)"
    "${compose[@]}" build app || fehler "Bauen fehlgeschlagen. Ein bisheriger Container läuft unverändert weiter."
    if [ "$nur_bauen" = ja ]; then
        echo "Gebaut: Stand $(git rev-parse --short HEAD)"
        return 0
    fi

    echo "Container starten …"
    if ! "${compose[@]}" up -d --no-build --force-recreate --wait --wait-timeout 180; then
        "${compose[@]}" logs --tail=40 app >&2 || true
        fehler "Start fehlgeschlagen, Protokoll oben. Ist der Port belegt: in docker/.env FINANCE_PORT=8095 setzen."
    fi

    # nur das eigene, abgelöste Image entfernen
    neu="$(docker image inspect -f '{{.Id}}' "$IMAGE")"
    if [ -n "$alt" ] && [ "$alt" != "$neu" ]; then
        docker image rm "$alt" > /dev/null 2>&1 || true
    fi

    port="$(docker port "$CONTAINER" 80/tcp | head -n 1)"
    echo
    ADRESSE="http://localhost:${port##*:}"
    echo "Container «$CONTAINER» läuft: $ADRESSE"
    einmalpasswort "$ADRESSE"
    echo "Protokoll:             docker logs -f $CONTAINER"
    echo "Anhalten:              docker stop $CONTAINER"
}

uebernehmen() { # Merge auf GitHub nach main, nur nach Rückfrage
    local antwort
    [ "$BRANCH" != main ] && [ -t 0 ] || return 0
    echo
    echo "Bitte zuerst im Browser prüfen. Danach: «$BRANCH» auf GitHub in main übernehmen?"
    read -r -p "j = ja, sonst bleibt GitHub unverändert: " antwort || return 0
    case "$antwort" in
        j | J | ja | Ja)
            git push origin "$TESTBRANCH:main" \
                || fehler "GitHub hat main nicht angenommen (Schutzregel oder neuer Stand). Bitte den Pull Request auf GitHub mergen."
            echo "main ist auf GitHub nachgeführt."
            ;;
        *) echo "GitHub bleibt unverändert." ;;
    esac
}

main() {
    local nur_bauen=nein
    case "${1:-}" in
        --ohne-pull | "") ;;
        --nur-bauen) nur_bauen=ja ;;
        -*) fehler "Unbekannte Option: $1 (erlaubt: BRANCH, --ohne-pull oder --nur-bauen)" ;;
    esac
    command -v git > /dev/null || fehler "Git fehlt: https://git-scm.com"
    command -v docker > /dev/null || fehler "Docker fehlt: https://www.docker.com/products/docker-desktop/"
    docker info > /dev/null 2>&1 || fehler "Docker läuft nicht. Bitte Docker Desktop starten und nochmals versuchen."

    BRANCH=main
    wechseln
    case "${1:-}" in
        --*) ;;
        *) auschecken_und_mergen "${1:-}" ;;
    esac
    bauen_und_starten "$nur_bauen"
    if [ "$nur_bauen" = nein ]; then
        uebernehmen
        echo "Bereit: $ADRESSE (Stand $(git rev-parse --short HEAD))"
    fi
}

# Alles in Funktionen: beim Auschecken kann sich diese Datei ändern, während sie läuft
main "$@"
exit
