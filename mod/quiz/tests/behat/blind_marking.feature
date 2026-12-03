@mod @mod_quiz
Feature: Anonymous marking in quizzes
  In order to mark fairly
  As a grader
  I need student identities hidden until they are revealed

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
      | marker1  | Marker    | 1        | marker1@example.com  |
      | student1 | Sam       | Student  | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | marker1  | C1     | teacher        |
      | student1 | C1     | student        |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype | name | questiontext   | defaultmark |
      | Test questions   | essay | TF1  | First question | 20          |
    And the following "activities" exist:
      | activity | name   | course | idnumber | grade | blindmarking |
      | quiz     | Quiz 1 | C1     | quiz1    | 20    | 1            |
    And quiz "Quiz 1" contains the following questions:
      | question | page |
      | TF1      | 1    |
    And user "student1" has attempted "Quiz 1" with responses:
      | slot | response |
      | 1    | Answer   |

  Scenario: A grader sees participant numbers instead of names
    When I am on the "Quiz 1" "mod_quiz > Grades report" page logged in as "marker1"
    Then I should see "Participant" in the "attempts" "table"
    And I should not see "Sam Student"
    And I should not see "student1@example.com"
    And I am on the "Quiz 1 > student1 > Attempt 1" "mod_quiz > Attempt review" page
    And I should not see "Sam Student"
    And I should see "Participant"

  Scenario: A teacher with the capability reveals identities
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as "teacher1"
    When I navigate to "Reveal student identities" in current page administration
    And I press "Reveal student identities"
    Then I should see "Student identities have been revealed."
    And I am on the "Quiz 1" "mod_quiz > Grades report" page logged in as "marker1"
    And I should see "Sam Student" in the "attempts" "table"

  Scenario: The participant column can be sorted
    When I am on the "Quiz 1" "mod_quiz > Grades report" page logged in as "marker1"
    Then "Participant" "link" should exist in the "attempts" "table"
