# Add an interface language

Add one profile to `config/interface.php` under the language code. Set its native menu name, text direction, font, number locale, date pattern, plural rule and brand. Existing profiles show how to configure a font preload or stylesheet and a default song language. Interface availability is separate from song language support.

Create the Laravel catalogue for that code under `resources/lang/`, using the English keys. Include the Help topic and article translations in `help.php`. Add form and system messages alongside the catalogue. Use the profile's matching-terms list for intentional matches, such as proper names or unchanged UI terminology.

Run `php artisan lang:check CODE` in the isolated build. The route prefix and Admin preview are created from the profile. The language stays off for the public until an administrator enables it.
