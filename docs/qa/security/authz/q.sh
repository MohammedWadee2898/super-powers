# helpers: source this
J=/tmp/qa/j
P=8000
xsrf() { python3 -c "import sys,urllib.parse;[print(urllib.parse.unquote(l.split('\t')[6].strip())) for l in open(sys.argv[1]) if '\tXSRF-TOKEN\t' in l]" "$1" | tail -1; }
# wlogin host user pass jarname [path] [field]
wlogin() { local h=$1 u=$2 p=$3 j=$J/$4 path=${5:-/login} f=${6:-username}; rm -f $j; curl -s -c $j -b $j -o /dev/null http://$h:$P$path; curl -s -c $j -b $j -o /dev/null -w "login $h $u -> %{http_code} %{redirect_url}\n" -H "X-XSRF-TOKEN: $(xsrf $j)" -H "Referer: http://$h:$P$path" --data-urlencode "$f=$u" --data-urlencode "password=$p" http://$h:$P$path; }
# w jar METHOD url [curl args...]  -> prints status + body head
w() { local j=$J/$1 m=$2 url=$3; shift 3; curl -s -c $j -b $j -X $m -H "X-XSRF-TOKEN: $(xsrf $j)" -H "X-Requested-With: XMLHttpRequest" -H "Accept: application/json, text/html" "$@" "$url"; }
ws() { local j=$J/$1 m=$2 url=$3; shift 3; curl -s -c $j -b $j -o /dev/null -w "%{http_code}" -X $m -H "X-XSRF-TOKEN: $(xsrf $j)" -H "X-Requested-With: XMLHttpRequest" -H "Accept: application/json, text/html" "$@" "$url"; }
A=http://alpha.superpowers.test:8000; B=http://beta.superpowers.test:8000; G=http://gamma.superpowers.test:8000; C=http://superpowers.test:8000
