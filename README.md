# Phone #

Custom profile field for phones.

Add a custom profile field for phone which validate the phone prefix and number length according to the country.
Also it could be associated with one of the user's phone fields phone1 or phone2.
Can be added to the identity provider list.

## Features ##

* Searchable list of countries, and optionally their flags (_Show country flags_ in the settings of each phone field).
* Accepts any number with the right length, or only mobile numbers (_Is mobile_).
* Numbers could be imported by CSV files in the international format (+201001234567 or 00201001234567), as
  EG-1001234567, or as a local number in the country of the site.

## Numbering rules ##

Moodle 4.5 and later validate the numbers by the libphonenumber library included in Moodle. The plugin has its own copy of
the numbering rules in `data/phonedata.json`, used in the older versions of Moodle and to accept the numbers which are
newer than the library.

The scheduled task _Update the phone numbering rules_ runs weekly to download the latest rules from the
[repository of the plugin](https://github.com/fmido88/moodle-profilefield_phone) to the data directory. No information about
the site or its users is sent, and the task could be disabled from _Site administration > Server > Scheduled tasks_.

## Installing via uploaded ZIP file ##

1. Log in to your Moodle site as an admin and go to _Site administration >
   Plugins > Install plugins_.
2. Upload the ZIP file with the plugin code. You should only be prompted to add
   extra details if your plugin type is not automatically detected.
3. Check the plugin validation report and finish the installation.

## Installing manually ##

The plugin can be also installed by putting the contents of this directory to

    {your/moodle/dirroot}/user/profile/field/phone

Afterwards, log in to your Moodle site as an admin and go to _Site administration >
Notifications_ to complete the installation.

Alternatively, you can run

    $ php admin/cli/upgrade.php

to complete the installation from the command line.

## License ##

2024 Mohammad Farouk <phun.for.physics@gmail.com>

This program is free software: you can redistribute it and/or modify it under
the terms of the GNU General Public License as published by the Free Software
Foundation, either version 3 of the License, or (at your option) any later
version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY
WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A
PARTICULAR PURPOSE.  See the GNU General Public License for more details.

You should have received a copy of the GNU General Public License along with
this program.  If not, see <https://www.gnu.org/licenses/>.
