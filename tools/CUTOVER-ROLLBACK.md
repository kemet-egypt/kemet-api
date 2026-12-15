# Kemet cutover: what was live before, and how to put it back

## Before the switch (recorded 2026-12-16 00:40 EET)
- LIVE site: https://kemet-egypt.onrender.com
  - Render static site `kemet-egypt`, service id `srv-dc56t549v7es739e3rng`,
    project `prj-dc56t4ui0phs73ckr1hg`, repo kemet-egypt/kemet-egypt, branch `main`.
  - Commit that was live: `2ed6ef87da9d1e458fe740fa821af390b590d911` (Supabase-backed site).
  - Deploy hook URL: /tmp/hook.txt (workspace box). POST to it to deploy the configured branch.
- API: https://kemet-api.onrender.com (service srv-dcgq87c9v7es73abqbr0). Not changed by this cutover.
- Database: Neon project `kemet` (connection string in /tmp/neon.txt). Not changed by this cutover.
- Supabase project `rgkywoyykgfdgqlagums` stays untouched and keeps serving the three AI functions.

## Rollback (one step, ~2 minutes)
    cd /downloads/kemet
    GIT_SSH_COMMAND="ssh -i ~/.ssh/kemet_deploy -o StrictHostKeyChecking=no" \
      git push --force git@github.com:kemet-egypt/kemet-egypt.git \
      2ed6ef87da9d1e458fe740fa821af390b590d911:main
    curl -X POST "$(cat /tmp/hook.txt)"
    # wait ~90 s, then check with a cache-busting query:
    curl -s -o /dev/null -w '%{http_code}\n' "https://kemet-egypt.onrender.com/?cb=$(date +%s)"

Nothing on the API or the database has to be undone: the cutover only changes which commit the
static site serves. The old site reads Supabase, which is untouched, so it works again as soon as
the old commit is back on `main`.
