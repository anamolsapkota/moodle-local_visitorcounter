@local @local_visitorcounter
Feature: Show the number of visitors
  In order to see how much the site is used
  As a visitor
  I need the visitor counter on every page

  @javascript
  Scenario: A browser is counted once, before and after login
    Given the following config values are set as admin:
      | startcount | 1000 | local_visitorcounter |
    When I am on site homepage
    And I am on site homepage
    Then I should see "Visitors: 1,001" in the ".local_visitorcounter" "css_element"
    And I should see "Today: 1" in the ".local_visitorcounter" "css_element"
    And I log in as "admin"
    And I should see "Visitors: 1,001" in the ".local_visitorcounter" "css_element"
