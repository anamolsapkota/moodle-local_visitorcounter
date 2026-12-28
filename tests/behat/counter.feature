@local @local_visitorcounter
Feature: Show the number of visitors
  In order to see how much the site is used
  As a visitor or a manager
  I need the visitor counter on every page and the visitor analytics report

  @javascript
  Scenario: A browser is counted once, before and after login
    Given the following config values are set as admin:
      | startcount | 1000 | local_visitorcounter |
    When I am on site homepage
    And I am on site homepage
    Then I should see "Visitors 1,001" in the ".local_visitorcounter" "css_element"
    And I should see "Today 1" in the ".local_visitorcounter" "css_element"
    And I log in as "admin"
    And I should see "Visitors 1,001" in the ".local_visitorcounter" "css_element"

  @javascript
  Scenario: An administrator sees which courses were opened and by whom
    Given the following "users" exist:
      | username | firstname | lastname |
      | sam      | Sam       | Lee      |
    And the following "courses" exist:
      | fullname | shortname |
      | Science  | SCI       |
    And the following "course enrolments" exist:
      | user | course | role    |
      | sam  | SCI    | student |
    And the following config values are set as admin:
      | enabled_stores | logstore_standard | tool_log |
    And I am on the "SCI" "Course" page logged in as "sam"
    And I log out
    When I log in as "admin"
    And I navigate to "Reports > Visitor analytics" in site administration
    And I follow "Last 7 days"
    Then I should see "Visits per day"
    And ".local_visitorcounter-report canvas" "css_element" should exist
    And I click on "Science" "link" in the ".local_visitorcounter-report" "css_element"
    And I should see "Sam Lee" in the ".local_visitorcounter-report" "css_element"

  Scenario: Someone who may only see the totals is not shown who opened a course
    Given the following "users" exist:
      | username | firstname | lastname |
      | sam      | Sam       | Lee      |
      | viewer   | Val       | Viewer   |
    And the following "courses" exist:
      | fullname | shortname |
      | Science  | SCI       |
    And the following "course enrolments" exist:
      | user | course | role    |
      | sam  | SCI    | student |
    And the following "roles" exist:
      | name   | shortname | context_system |
      | Totals | totals    | 1              |
    And the following "permission overrides" exist:
      | capability                      | permission | role   | contextlevel | reference |
      | local/visitorcounter:viewreport | Allow      | totals | System       |           |
    And the following "role assigns" exist:
      | user   | role   | contextlevel | reference |
      | viewer | totals | System       |           |
    And the following config values are set as admin:
      | enabled_stores | logstore_standard | tool_log |
    And I am on the "SCI" "Course" page logged in as "sam"
    And I log out
    When I log in as "viewer"
    And I visit "/local/visitorcounter/report.php"
    Then I should see "Science" in the ".local_visitorcounter-report" "css_element"
    And "Science" "link" should not exist in the ".local_visitorcounter-report" "css_element"

  Scenario: An administrator compares cohorts and finds who has not opened a course
    Given the following "users" exist:
      | username | firstname | lastname |
      | sam      | Sam       | Lee      |
      | kim      | Kim       | Rai      |
      | alex     | Alex      | Roy      |
    And the following "cohorts" exist:
      | name    | idnumber |
      | Grade 8 | G8       |
    And the following "cohort members" exist:
      | user | cohort |
      | sam  | G8     |
      | kim  | G8     |
    And the following "courses" exist:
      | fullname | shortname |
      | Science  | SCI       |
    And the following "course enrolments" exist:
      | user | course | role    |
      | sam  | SCI    | student |
      | kim  | SCI    | student |
      | alex | SCI    | student |
    And the following config values are set as admin:
      | enabled_stores | logstore_standard | tool_log |
    And I am on the "SCI" "Course" page logged in as "sam"
    And I log out
    When I log in as "admin"
    And I visit "/local/visitorcounter/report.php"
    Then I should see "1 (50%)" in the "Grade 8" "table_row"
    And I click on "Grade 8" "link" in the "#local_visitorcounter-groups" "css_element"
    And I should see "50% of members" in the ".local_visitorcounter-report" "css_element"
    And I click on "Science" "link" in the ".local_visitorcounter-report" "css_element"
    And I should see "Sam Lee" in the ".local_visitorcounter-report" "css_element"
    And I should not see "Kim Rai" in the ".local_visitorcounter-report" "css_element"
    And I follow "Not opened (1)"
    And I should see "Kim Rai" in the ".local_visitorcounter-report" "css_element"
    And I should not see "Sam Lee" in the ".local_visitorcounter-report" "css_element"
    And I should not see "Alex Roy" in the ".local_visitorcounter-report" "css_element"
