#!/usr/bin/env bash
# R-09 (A.8.6 Gestión de la capacidad): medición de CPU y RAM del VPS (Ubuntu Server 24.04 ARM64).
#
# Uso:
#   scripts/monitoreo_recursos.sh            -> agrega una medición al CSV
#   scripts/monitoreo_recursos.sh --resumen  -> calcula el indicador del informe:
#        (mediciones con CPU y RAM bajo 80 % / mediciones totales) x 100   (meta >= 95 %)
#
# Tarea programada del servidor (cron) cada 5 minutos durante la matrícula:
#   */5 * * * * /ruta/del/sistema/scripts/monitoreo_recursos.sh
#
# Archivo de salida: storage/logs/recursos_vps.csv (fecha;cpu_%;ram_%;carga_1min)

set -euo pipefail

BASE="$(cd "$(dirname "$0")/.." && pwd)"
CSV="${RECURSOS_CSV:-$BASE/storage/logs/recursos_vps.csv}"
UMBRAL="${RECURSOS_UMBRAL:-80}"

if [[ "${1:-}" == "--resumen" ]]; then
    [[ -f "$CSV" ]] || { echo "Aún no hay mediciones en $CSV"; exit 1; }
    awk -F';' -v u="$UMBRAL" 'NR > 1 {
            total++
            if ($2 < u && $3 < u) bajo++
            if ($2 > maxcpu) maxcpu = $2
            if ($3 > maxram) maxram = $3
            if (NR == 2) desde = $1
            hasta = $1
        }
        END {
            if (total == 0) { print "Sin mediciones."; exit 1 }
            pct = bajo * 100 / total
            printf "Periodo: %s a %s\n", desde, hasta
            printf "Mediciones totales: %d\n", total
            printf "Mediciones con CPU y RAM bajo %d %%: %d\n", u, bajo
            printf "Indicador R-09: %.2f %% (meta >= 95 %%) -> %s\n", pct, (pct >= 95 ? "CUMPLE" : "NO CUMPLE")
            printf "CPU máxima: %.1f %% | RAM máxima: %.1f %%\n", maxcpu, maxram
        }' "$CSV"
    exit 0
fi

mkdir -p "$(dirname "$CSV")"
[[ -f "$CSV" ]] || echo "fecha;cpu_pct;ram_pct;carga_1min" > "$CSV"

# CPU: dos lecturas de /proc/stat separadas por 1 segundo.
read -r _ u1 n1 s1 i1 w1 x1 y1 z1 _ < /proc/stat
sleep 1
read -r _ u2 n2 s2 i2 w2 x2 y2 z2 _ < /proc/stat
total=$(( (u2+n2+s2+i2+w2+x2+y2+z2) - (u1+n1+s1+i1+w1+x1+y1+z1) ))
ocioso=$(( (i2+w2) - (i1+w1) ))
cpu=$(awk -v t="$total" -v o="$ocioso" 'BEGIN { printf "%.1f", (t > 0 ? (t - o) * 100 / t : 0) }')

# RAM usada = total - disponible (MemAvailable).
# Si el kernel no informa MemAvailable, se usa MemFree + Buffers + Cached.
ram=$(awk '/^MemTotal:/ {t=$2} /^MemAvailable:/ {a=$2} /^MemFree:/ {f=$2} /^Buffers:/ {b=$2} /^Cached:/ {c=$2}
    END { if (a == "") a = f + b + c; printf "%.1f", (t - a) * 100 / t }' /proc/meminfo)
carga=$(cut -d' ' -f1 /proc/loadavg)

echo "$(date '+%Y-%m-%d %H:%M:%S');$cpu;$ram;$carga" >> "$CSV"
