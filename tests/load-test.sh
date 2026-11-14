#!/usr/bin/env bash
# How the site holds up under many people at once (Apache's `ab`). Prints requests/second and the 95th/99th
# percentile per page. Run it against a local or staging copy, never against the live site.
#
#   BASE_URL=http://localhost/aqarat [C=50] [N=2000] tests/load-test.sh
set -u
: "${BASE_URL:?set BASE_URL}"
C=${C:-50}; N=${N:-2000}
listing=$(curl -s -o /dev/null -w '%{redirect_url}' "$BASE_URL/property/1"); [ -n "$listing" ] || listing="$BASE_URL/property/1"
printf '%-46s %8s %7s %7s\n' page req/s p95ms p99ms
for u in "$BASE_URL/" "$BASE_URL/properties" "$BASE_URL/properties?place=c1&type=house" "$BASE_URL/properties?q=villa%20erbil" "$BASE_URL/offices" "$listing"; do
    r=$(ab -q -k -c "$C" -n "$N" "$u" 2>&1)
    printf '%-46s %8s %7s %7s\n' "$(sed "s#$BASE_URL##" <<<"$u" | cut -c1-46)" \
        "$(awk '/Requests per second/ {print int($4)}' <<<"$r")" "$(awk '$1=="95%" {print $2}' <<<"$r")" "$(awk '$1=="99%" {print $2}' <<<"$r")"
done
