# Drupal Module: Alter Partials

**Author:** Aaron Klump  <sourcecode@intheloftstudios.com>

## Quick Start

1. Enable this module.
1. Load any node page in your browser.
1. In your theme create a folder _alter_partials/_.
1. In that folder, create _node--default.inc_ with the following snippet.

        <?php

        $build = [
          '#markup' => 'Hello world!',
        ];

1. Now reload the node page.
1. Because you set `$build` to a render array to print `Hello World!`, that is used in place of the default render array.
1. To see the default array change the contents of _node--default.inc_ to something like:

        <?php

        use Drupal\Core\Render\Element;

        print '<pre>';
        print_r(array_keys($build));
        print '</pre>';
        die;


## What Happened?

In it's simplest form, use a partial file to alter `$build` and you can control the output of things using render arrays programatically.

This module allows you to use partial files much the same way that you use tpl files in your theme, to alter build arrays.  All files should be placed in a subfolder of your theme called `alter_partials`.  This is in lieu of placing lots of changes in one big `hook_HOOK_alter()` function, which may get unruly.

Support exists for several entities.

By creating one of those files in your theme directory and manipulating the `$build` or `$var` variables, you will affect change.

For performance reasons, you must include the view mode.

## View modes field

An extra field is provided to serve as a UI indicator that the view mode is not being configured via the UI, but instead via code.  It reads _Display managed in code_.  The intention is that for a given display mode, you can show only this field and it will be a clear sign to the content managers why they cannot configure the view mode using normal field means.  For more info see `hook_alter_partials_entities_in_code_alter()`.
* When you create a partial file, it should automatically cause this new view mode field to appear; if it doesn't look into `hook_alter_partials_entities_in_code_alter()`

## Install with Composer

Because this is an unpublished, custom Drupal module, the way you install and depend on it is a little different than published, contributed modules.

* Add the following to the **root-level** _composer.json_ in the `repositories` array:
    ```json
    {
     "type": "github",
     "url": "https://github.com/aklump/drupal_alter_partials"
    }
    ```
* Add the installed directory to **root-level** _.gitignore_
  
   ```php
   /web/modules/custom/alter_partials/
   ```
* Proceed to either A or B, but not both.
---
### A. Install Standalone
* Require _alter_partials_ at the **root-level**.
    ```
    composer require aklump_drupal/alter_partials:^1.3
    ```
---
### B. Depend on This Module

(_Replace `my_module` below with your module (or theme's) real name._)

* Add the following to _my_module/composer.json_ in the `repositories` array. (_Yes, this is done both here and at the root-level._)
    ```json
    {
     "type": "github",
     "url": "https://github.com/aklump/drupal_alter_partials"
    }
    ```
* From the depending module (or theme) directory run:
    ```
    composer require aklump_drupal/alter_partials:^1.3 --no-update
    ```

* Add the following to _my_module.info.yml_ in the `dependencies` array:
    ```yaml
    aklump_drupal:alter_partials
    ```
* Back at the **root-level** run `composer update vendor/my_module`


---
### Enable This Module

* Re-build Drupal caches, if necessary.
* Enable this module, e.g.,
  ```shell
  drush pm-enable alter_partials
  ```

## Advanced Configuration

1. It is possible for modules to provide alter partials as well.  Refer to `alter_partials.api.php` for more info.

## Development

* During development you can disable the caching and thereby avoid having to drupal cache clear when adding new partials; you should not do this on production though.  To do so add the following line to your settings.php file:

        $conf['alter_partials.settings']['cache'] = false;

* There is an included module `alter_partials_dev` which should not be enabled in a production environment.
* The above cache disable is accomplished for you when you enable `alter_partials_dev` module, which also provides a block to help with filenames.  Enable the module and visit the blocks admin page and assign it to a region.  That block will populate with all the possible filenames that could have been used for that page (requires JS).

## Design Decisions/Rationale

With the move toward smaller partials like in SASS I though it would be easier to manage code doing things this way rather than hundreds of lines of a function all wrapped in node_view_alter().

## Support My Open Source Work

If you’ve found this project useful, please consider supporting its ongoing maintenance. Even a small contribution helps fund updates, fixes, and new ideas.


  * [Sponsor on GitHub](https://github.com/sponsors/aklump)

  * [Buy Me a Coffee](https://buymeacoffee.com/aklump)

  * [paypal.com](https://www.paypal.com/cgi-bin/webscr?cmd=_s-xclick&hosted_button_id=4E5KZHDQCEUV8&item_name=Open%20Source%20Sponsorship)


##Contact
* **In the Loft Studios**
* Aaron Klump - Developer
* PO Box 29294 Bellingham, WA 98228-1294
* _skype_: intheloftstudios
* _d.o_: aklump
* <http://www.InTheLoftStudios.com>
