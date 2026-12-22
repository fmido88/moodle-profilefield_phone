@profilefield @profilefield_phone @javascript
Feature: Phone profile field
  In order to have correct phone numbers of the users
  As a user
  I need to select my country and write my number easily

  Background:
    Given the following config values are set as admin:
      | country | EG |
    And the following "custom profile fields" exist:
      | datatype | shortname | name   | param1 | param3 |
      | phone    | mobile    | Mobile | 1      | 1      |
    And the following "users" exist:
      | username | firstname | lastname | email                | country |
      | student1 | Student   | One      | student1@example.com | EG      |

  Scenario: Save a number in the default country
    Given I log in as "student1"
    And I open my profile in edit mode
    And I expand all fieldsets
    Then "[data-region='selected-flag'][src*='flags%2Feg'], [data-region='selected-flag'][src*='flags/eg']" "css_element" should be visible
    When I set the field "profile_field_mobile[number]" to "0100 123 4567"
    And I press "Update profile"
    And I follow "Profile" in the user menu
    Then I should see "+201001234567"

  Scenario: Search for another country and select it
    Given I log in as "student1"
    And I open my profile in edit mode
    And I expand all fieldsets
    When I click on "[data-action='toggle-countries']" "css_element"
    And I set the field "Search by country name or code" to "germ"
    Then "[role='option'][data-value='DE']" "css_element" should be visible
    And "[role='option'][data-value='EG']" "css_element" should not be visible
    When I click on "[role='option'][data-value='DE']" "css_element"
    Then I should see "+49" in the "[data-region='selected-code']" "css_element"
    And "[role='option'][data-value='DE']" "css_element" should not be visible
    When I set the field "profile_field_mobile[number]" to "01734567890"
    And I press "Update profile"
    And I follow "Profile" in the user menu
    Then I should see "+491734567890"

  Scenario: Select the country by the keyboard
    Given I log in as "student1"
    And I open my profile in edit mode
    And I expand all fieldsets
    When I click on "[data-action='toggle-countries']" "css_element"
    And I set the field "Search by country name or code" to "+44"
    And I press the enter key
    Then I should see "+44" in the "[data-region='selected-code']" "css_element"
    And "[data-region='countries-dropdown']" "css_element" should not be visible

  Scenario: The country is selected by writing the whole number
    Given I log in as "student1"
    And I open my profile in edit mode
    And I expand all fieldsets
    When I set the field "profile_field_mobile[number]" to "+44 7400 123456"
    And I press the tab key
    Then I should see "+44" in the "[data-region='selected-code']" "css_element"
    And the field "profile_field_mobile[number]" matches value "7400123456"
    When I press "Update profile"
    And I follow "Profile" in the user menu
    Then I should see "+447400123456"

  Scenario: A number which is not a mobile is refused with an example
    Given I log in as "student1"
    And I open my profile in edit mode
    And I expand all fieldsets
    When I set the field "profile_field_mobile[number]" to "0223456789"
    And I press "Update profile"
    Then I should see "This is not a valid mobile number in the selected country. Example: 1001234567"

  Scenario: The flags are shown only if they are enabled
    Given the following "custom profile fields" exist:
      | datatype | shortname | name | param1 |
      | phone    | home      | Home | 0      |
    When I log in as "student1"
    And I open my profile in edit mode
    And I expand all fieldsets
    Then "[data-groupname='profile_field_mobile'] [data-region='selected-flag']" "css_element" should exist
    And "[data-groupname='profile_field_home'] [data-action='toggle-countries']" "css_element" should exist
    And "[data-groupname='profile_field_home'] [data-region='selected-flag']" "css_element" should not exist

  Scenario: An admin adds a phone field with flags
    Given I log in as "admin"
    And I navigate to "Users > Accounts > User profile fields" in site administration
    When I click on "Create a new profile field" "link"
    And I click on "Phone" "link"
    And I set the following fields to these values:
      | Short name         | whatsapp |
      | Name               | WhatsApp |
      | Show country flags | 1        |
    And I click on "Save changes" "button"
    Then I should see "WhatsApp"
