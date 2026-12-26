#!/usr/bin/env bash
# Sur un émulateur : installe l'APK, le lance et échoue s'il plante. Usage : essai-apk.sh fichier.apk
set -u
paquet=com.jawladev.madar
adb install -r "$1" || exit 1
adb logcat -c
adb shell am start -W -n $paquet/.LauncherActivity || exit 1
sleep 20
adb logcat -d > logcat.txt
if grep -A15 'FATAL EXCEPTION' logcat.txt | grep -q "$paquet"; then
  grep -A30 'FATAL EXCEPTION' logcat.txt
  echo "::error::l'application plante au lancement ($1)"; exit 1
fi
grep -qE "(Displayed|Start proc).*$paquet" logcat.txt || { echo "::error::l'application n'a pas démarré"; exit 1; }
echo "lancement sans plantage : $1"
adb uninstall $paquet
