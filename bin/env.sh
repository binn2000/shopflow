# Source this to use ShopFlow toolchain in the current shell:  source bin/env.sh
export SHOPFLOW_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]:-$0}")/.." && pwd)"
export PATH="$SHOPFLOW_ROOT/bin/shims:$PATH"
