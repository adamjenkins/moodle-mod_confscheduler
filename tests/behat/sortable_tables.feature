@mod @mod_confscheduler
Feature: Sort the list of conference schedules in a course
  In order to find a schedule quickly
  As a teacher
  I need to sort the course's list of schedules by clicking the column header

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the conference schedule "Middle schedule" exists in course "C1"
    And the conference schedule "Alpha schedule" exists in course "C1"
    And the conference schedule "Zulu schedule" exists in course "C1"

  Scenario: Clicking the Name header sorts the schedules both ways
    Given I am on the "C1" "mod_confscheduler > Index" page logged in as "teacher1"
    And "Middle schedule" "link" should appear before "Alpha schedule" "link"
    When I click on "Name" "link" in the "region-main" "region"
    Then "Alpha schedule" "link" should appear before "Middle schedule" "link"
    And "Middle schedule" "link" should appear before "Zulu schedule" "link"
    When I click on "Name" "link" in the "region-main" "region"
    Then "Zulu schedule" "link" should appear before "Middle schedule" "link"
    And "Middle schedule" "link" should appear before "Alpha schedule" "link"
