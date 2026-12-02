@mod @mod_mlarena
Feature: Link an ML-Arena course by its join code
  In order to send my students to an ML-Arena course
  As a teacher
  I need an ML-Arena activity that shows the join code and the enrol button, even when ML-Arena cannot be reached

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | student1 | Student   | 1        | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    # No network: the base URL is a closed local port, which the site's cURL security
    # also blocks, so the course card fails at once instead of waiting for a timeout.
    And the following config values are set as admin:
      | baseurl        | http://127.0.0.1:9 | mod_mlarena |
      | requesttimeout | 2                  | mod_mlarena |

  Scenario: A teacher adds a course link and sees the enrol button and the join code
    Given I log in as "teacher1"
    When I add a "mlarena" activity to course "Course 1" section "1" and I fill the form with:
      | Name             | ML-Arena course    |
      | Link type        | Course (join code) |
      | Course join code | BEHAT42            |
    And I am on the "ML-Arena course" "mlarena activity" page
    Then I should see "Open course on ML-Arena"
    And I should see "Use the join code BEHAT42 to enrol on ML-Arena."
    And I should see "The details could not be loaded from ML-Arena right now."

  Scenario: A student is sent to the enrolment page of the join code
    Given the following "activities" exist:
      | activity | course | name            | reftype | joincode |
      | mlarena  | C1     | ML-Arena course | course  | BEHAT42  |
    When I am on the "ML-Arena course" "mlarena activity" page logged in as "student1"
    Then "//a[@href='http://127.0.0.1:9/enroll/BEHAT42']" "xpath_element" should exist
    And I should see "Use the join code BEHAT42 to enrol on ML-Arena."
    And I should see "The details could not be loaded from ML-Arena right now."
