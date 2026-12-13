# pizzaiolo.lt (built site)

This repo holds the **built** static site (output of `tools/build.py`). Every push to `main`
is deployed automatically: GitHub Actions calls `https://pizzaiolo.lt/deploy.php`, which downloads
this repo's `main` and syncs it into `public_html`. Do not edit files on the server by hand.
