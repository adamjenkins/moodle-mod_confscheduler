@mod @mod_confscheduler
Feature: Open a conference schedule and manage its schedule-change notification
  In order to tell speakers when their talks are scheduled
  As a teacher
  I need to edit the notification from the schedule page, which students cannot do

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the conference schedule "Main schedule" exists in course "C1"

  Scenario: A student sees the schedule but no notification controls
    When I am on the "Main schedule" "confscheduler activity" page logged in as "student1"
    Then I should see "Main schedule"
    And I should see "Export my timetable"
    And I should not see "Manage notifications"

  Scenario: A teacher saves the schedule-change notification
    When I am on the "Main schedule" "confscheduler activity" page logged in as "teacher1"
    And I follow "Manage notifications"
    And I set the field "Subject" to "Your talk has moved"
    And I press "Save changes"
    Then I should see "Notification template saved."
    And the field "Subject" matches value "Your talk has moved"
