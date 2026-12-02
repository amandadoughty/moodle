@mod @mod_assign @core_user
Feature: Blind marking shows a user identifier when a user identifier service is enabled
  In order to mark anonymously with identifiers that are stable across assignments
  As a teacher
  I need to see a user identifier instead of "Participant N" until identities are revealed

  Background:
    Given the following config values are set as admin:
      | useridentifier_service | useridentifier_hash\plugin |
      | useridentifier_key     | behatkey                   |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | One      | teacher1@example.com |
      | student1 | Student   | One      | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name     | assignsubmission_onlinetext_enabled | blindmarking |
      | assign   | C1     | Assign 1 | 1                                   | 1            |
    And the following "mod_assign > submissions" exist:
      | assign   | user     | onlinetext                         |
      | Assign 1 | student1 | I'm the student's first submission |

  @javascript
  Scenario: The teacher sees a user identifier rather than a participant number or the student's name
    When I am on the "Assign 1" "assign activity" page logged in as teacher1
    And I navigate to "Submissions" in current page administration
    Then I should see the "student1" useridentifier in the "I'm the student's first submission" "table_row"
    And I should not see "Student One" in the "I'm the student's first submission" "table_row"
    And I should not see "Participant" in the "I'm the student's first submission" "table_row"

  @javascript
  Scenario: The student's name is shown after identities are revealed
    Given I am on the "Assign 1" "assign activity" page logged in as teacher1
    And I follow "Reveal student identities"
    And I press "Continue"
    When I navigate to "Submissions" in current page administration
    Then I should not see the "student1" useridentifier in the "Student One" "table_row"
    And I should not see "Participant" in the "Student One" "table_row"

  @javascript
  Scenario: The grader page shows the user identifier rather than the student's name
    Given I am on the "Assign 1" "assign activity" page logged in as teacher1
    And I navigate to "Submissions" in current page administration
    When I click on "Grade actions" "actionmenu" in the "I'm the student's first submission" "table_row"
    And I choose "Grade" in the open action menu
    Then I should see the "student1" useridentifier in the "region-main" "region"
    And I should not see "Student One" in the "region-main" "region"
