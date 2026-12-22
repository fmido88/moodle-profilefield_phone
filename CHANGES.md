# Changes

## 2.0.0

### New
- The country and the number are one control with a searchable list of countries, which works by keyboard and in the
  right to left languages. The placeholder is an example of the numbers in the selected country.
- New option in each phone field to show the country flags.
- Typing or pasting a number with its calling code selects the country.
- A weekly scheduled task downloads the latest numbering rules to the data directory.
- 13 more regions, numbers written in Arabic and Persian digits, and Moodle 5.3 support.

### Changed
- "Is mobile" fields accept only real mobile numbers. Before, only the length was checked, so many landlines were
  accepted. The numbers already saved are kept as long as they are not changed.
- Moodle 4.5 and later validate by the library included in Moodle. Older versions use the plugin's own rules, which are
  now as accurate.
- `helper::get_user_by_phone()` matches the whole number, not its last digits, and accepts the international format.
- The country element in the forms is a normal select, not autocomplete.

### Fixed
- Importing numbers of countries other than the site's country by CSV files and web services.
- The associated phone field got the previous number, not the new one.
- Numbers written with spaces were cut, and the first zero of the Italian numbers was lost.
- Numbers of the same user or others stored with or without the first zero are now recognised as the same number.
- Output which is not a phone number is escaped (#11).
- The phone numbers are now included in the privacy exports and deletions.
- Saving a phone field many times repeated it in the user identity setting.
