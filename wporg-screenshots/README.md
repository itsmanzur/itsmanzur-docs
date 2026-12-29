# WordPress.org listing assets

For a release, copy only the files directly in this folder (`*.gif` and `screenshot-*.png`) to the top-level `assets/` folder of the plugin's SVN repository. Do not copy this README or `source/`.

- Delete `icon-128x128.png`, `icon-256x256.png`, and any `banner-*.png` or `banner-*.jpg` from SVN `assets/`. A still image with the same name can be shown instead of the animated GIF.
- Set the MIME types so that browsers show the files: `svn propset svn:mime-type image/gif *.gif` and `svn propset svn:mime-type image/png *.png`.
- Screenshot captions are in `readme.txt`, in the same order as the file numbers.

`source/` holds the editable icon and banner, the build scripts, and still versions in `source/static/`.
