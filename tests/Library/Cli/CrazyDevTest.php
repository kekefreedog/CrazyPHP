<?php declare(strict_types=1);
/**
 * CrazyDev Tests
 *
 * Exercise the repository command with disposable Git branches and offline tools.
 *
 * PHP version 8.3.0
 *
 * @package    kzarshenas/crazyphp
 * @author     kekefreedog <kevin.zarshenas@gmail.com>
 * @copyright  2026 Kévin Zarshenas
 */
namespace Tests\Library\Cli;

/**
 * Dependances
 */
use PHPUnit\Framework\Attributes\TestWith;
use CrazyPHP\Library\File\File;
use PHPUnit\Framework\TestCase;

/**
 * CrazyDev Test
 *
 * Verify the standalone command without access to a developer account or checkout.
 */
final class CrazyDevTest extends TestCase {

    /** Private Constants
     ******************************************************
     */

    /** @var string Subject, two description lines, blank terminator and branch type */
    private const IDEA = "1\nTopic\n  First line  \nSecond line\n\nfeature\n";

    /** @var string Branch linked to the issue returned by the GitHub fixture */
    private const BRANCH = "feature/42-topic";

    /** Private Parameters
     ******************************************************
     */

    /** @var string Temporary home containing all repositories and test tools */
    private string $_root;

    /** @var string Working copy used by the command */
    private string $_repo;

    /** Public Method | Preparation
     ******************************************************
     */

    /**
     * Set Up The Isolated Command
     *
     * @return void
     */
    protected function setUp():void {

        # Locate the real command
        $library = dirname(__DIR__, 3);

        # Keep recorded calls outside the worktree
        $this->_root = sys_get_temp_dir()."/crazydev ".bin2hex(random_bytes(6));

        # Reserve a separate repository for each test
        $this->_repo = $this->_root."/repo";

        # Create the repository entrypoint directory
        mkdir($this->_repo."/bin", 0700, true);

        # Use the actual script with its own repository root
        copy($library."/bin/CrazyDev", $this->_repo."/bin/CrazyDev");

        # Preserve the executable mode in Git
        chmod($this->_repo."/bin/CrazyDev", 0755);

        # Identify this checkout as the framework
        file_put_contents($this->_repo."/composer.json", '{"name":"kzarshenas/crazyphp"}');

        # Resolve external commands only through the fixture
        mkdir($this->_root."/tools");

        # Run the real environment filter before the simulated test commands
        symlink("/usr/bin/env", $this->_root."/tools/env");

        # Present a GitHub origin while routing all Git operations to local files
        $this->_tool(
            "git",
            <<<'SH'
            printf 'git %s\n' "$*" >> "$HOME/calls"
            if [ "$1" = "--no-pager" ] && [ "$2" = remote ] && [ "$3" = get-url ]; then
                if [ "$4" = "--push" ] && [ -n "${REDIRECT-}" ]; then
                    echo "$REDIRECT"
                else
                    echo "https://github.com/kekefreedog/CrazyPHP.git"
                fi
                exit 0
            fi
            PATH="$GIT_PATH" exec git "$@"
            SH
        );

        # Record publication arguments and provision only a local issue branch
        $this->_tool(
            "gh",
            <<<'SH'
            printf 'gh %s %s\n' "$1" "$2" >> "$HOME/calls"
            case "$1 $2" in
                "api user") echo maintainer ;;
                "issue create")
                    printf '%s\n' "$@" > "$HOME/issue"
                    echo https://github.com/kekefreedog/CrazyPHP/issues/42 ;;
                "issue develop")
                    git -C "$HOME/origin.git" branch "$7" main ;;
                "pr create")
                    printf '%s\n' "$@" > "$HOME/draft"
                    echo https://github.com/kekefreedog/CrazyPHP/pull/50 ;;
                "pr list")
                    head=$(/bin/cat "$HOME/merged")
                    merge=$(git -C "$HOME/origin.git" rev-parse refs/heads/main)
                    /bin/cat <<JSON
            [{"number":50,"state":"MERGED","headRefName":"feature/42-topic","headRefOid":"$head","baseRefName":"main",
             "isCrossRepository":false,"mergeCommit":{"oid":"$merge"},
             "closingIssuesReferences":[{"number":42,"url":"https://github.com/kekefreedog/CrazyPHP/issues/42"}]}]
            JSON
                    ;;
                "issue view") echo '{"state":"CLOSED"}' ;;
                "api graphql")
                    if [ -f "$HOME/merged" ]; then
                        echo '[{"data":{"repository":{"pullRequests":{"nodes":[]}}}}]'
                        exit 0
                    fi
                    head=$(git -C "$HOME/origin.git" rev-parse --verify --quiet refs/heads/feature/42-topic || :)
                    if [ -f "$HOME/stale-head" ]; then
                        head=$(/bin/cat "$HOME/stale-head")
                    fi
                    /bin/cat <<JSON
            [{"data":{"repository":{"pullRequests":{"nodes":[
                {"number":49,"title":"Other","headRefName":"other","isDraft":false,"baseRefName":"main","isCrossRepository":false,
                 "updatedAt":"2026-12-03","closingIssuesReferences":{"nodes":[
                    {"number":41,"state":"OPEN","viewerDidAuthor":false,"repository":{"nameWithOwner":"kekefreedog/CrazyPHP"}},
                    {"number":40,"state":"CLOSED","viewerDidAuthor":true,"repository":{"nameWithOwner":"kekefreedog/CrazyPHP"}}]}},
                {"number":50,"title":"Linked","headRefName":"feature/42-topic","isDraft":true,"baseRefName":"main","isCrossRepository":false,
                 "updatedAt":"2026-12-02","headRefOid":"$head","commits":{"nodes":[{"commit":{"statusCheckRollup":{"state":"PENDING"}}}]},
                 "closingIssuesReferences":{"nodes":[{"number":42,"title":"Topic","state":"OPEN","viewerDidAuthor":true,"repository":{"nameWithOwner":"kekefreedog/CrazyPHP"}}]}},
                {"number":54,"title":"Shared","headRefName":"shared","isDraft":false,"baseRefName":"main","isCrossRepository":false,
                 "updatedAt":"2026-12-01","closingIssuesReferences":{"nodes":[
                    {"number":45,"state":"OPEN","viewerDidAuthor":false,"repository":{"nameWithOwner":"kekefreedog/CrazyPHP"}},
                    {"number":46,"state":"OPEN","viewerDidAuthor":true,"repository":{"nameWithOwner":"kekefreedog/CrazyPHP"}}]}},
                {"number":51,"title":"Unlinked","headRefName":"unlinked","baseRefName":"main","isCrossRepository":false,
                 "closingIssuesReferences":{"nodes":[]}},
                {"number":52,"title":"Closed","headRefName":"closed","baseRefName":"main","isCrossRepository":false,
                 "closingIssuesReferences":{"nodes":[{"number":43,"state":"CLOSED","repository":{"nameWithOwner":"kekefreedog/CrazyPHP"}}]}},
                {"number":53,"title":"Fork","headRefName":"fork","baseRefName":"main","isCrossRepository":true,
                 "closingIssuesReferences":{"nodes":[{"number":44,"state":"OPEN","repository":{"nameWithOwner":"kekefreedog/CrazyPHP"}}]}}
            ]}}}}]
            JSON
                    ;;
                *) exit 99 ;;
            esac
            SH
        );

        # Record checks without recursively executing PHPUnit or package scripts
        foreach([
            "composer",
            "npm"
        ] as $tool){

            # Fail if credentials leak, the frontend timezone changes or a failure is requested
            $this->_tool(
                $tool,
                <<<'SH'
                name="${0##*/} $1"
                printf '%s\n' "$name" >> "$HOME/checks"
                [ -z "${GH_TOKEN-}${GITHUB_TOKEN-}${GH_ENTERPRISE_TOKEN-}${GITHUB_ENTERPRISE_TOKEN-}" ] || exit 91
                [ "${0##*/}" != npm ] || [ "${TZ-}" = UTC ] || exit 92
                [ "$name" != "${FAIL_CHECK-}" ] || exit 93
                SH
            );

        }

    }

    /**
     * Remove The Disposable Checkout
     *
     * @return void
     */
    protected function tearDown():void {

        # Remove only this test's files and links
        File::removeWithin(dirname($this->_root), basename($this->_root));

    }

    /** Public Method | Tests
     ******************************************************
     */

    /**
     * Test Standalone Help
     *
     * @return void
     */
    public function testHelpNeedsNoRepositoryOrTools():void {

        # Request help before initializing Git
        [$status, $output, $error] = $this->_run(
            [
                PHP_BINARY,
                "bin/CrazyDev",
                "--help"
            ]
        );

        # Expect successful standalone help
        self::assertSame(0, $status, $error);

        # Check that the repository command is identified
        self::assertStringContainsString("bin/CrazyDev", $output);

        # Keep the application bootstrap and external clients out of help
        self::assertFileDoesNotExist($this->_root."/calls");

    }

    /**
     * Test Refusal Of Application Flags
     *
     * @param string $flag Application-only option
     * @return void
     */
    #[TestWith([
        "--yes"
    ])]
    #[TestWith([
        "--docker"
    ])]
    public function testApplicationOptionsAreRejected(string $flag):void {

        # Attempt to run with an application flag
        [$status, , $error] = $this->_run(
            [
                PHP_BINARY,
                "bin/CrazyDev",
                $flag
            ]
        );

        # Require a nonzero exit
        self::assertSame(1, $status);

        # Identify the usage error
        self::assertStringContainsString("Usage:", $error);

        # Avoid starting Git or GitHub
        self::assertFileDoesNotExist($this->_root."/calls");

    }

    /**
     * Test Application Protection
     *
     * @param string $section Composer dependency section
     * @return void
     */
    #[TestWith([
        "require"
    ])]
    #[TestWith([
        "require-dev"
    ])]
    public function testApplicationIsRejectedBeforeGit(string $section):void {

        # Simulate the installed command in a consuming project
        mkdir($this->_repo."/vendor/kzarshenas/crazyphp", 0700, true);

        # Link to the command as a path installation would
        symlink($this->_repo."/bin", $this->_repo."/vendor/kzarshenas/crazyphp/bin");

        # Identify the consuming project
        $manifest = json_encode(
            [
                $section    =>  [
                    "kzarshenas/crazyphp"    =>  "*"
                ]
            ],
            JSON_THROW_ON_ERROR
        );

        # Write the project manifest
        file_put_contents($this->_repo."/composer.json", $manifest);

        # Supply answers that must never reach the workflow
        [$status, , $error] = $this->_run(
            [
                PHP_BINARY,
                "vendor/kzarshenas/crazyphp/bin/CrazyDev"
            ],
            "1\nTopic\nBody\n\nfeature\ny\n"
        );

        # Require refusal of application mode
        self::assertSame(1, $status);

        # Distinguish application detection from a generic root error
        self::assertStringContainsString("application detected", $error);

        # Keep the application intact
        self::assertStringEqualsFile($this->_repo."/composer.json", $manifest);

        # Verify the early exit precedes every repository operation
        self::assertFileDoesNotExist($this->_root."/calls");

    }

    /**
     * Test Push Destination Validation
     *
     * @return void
     */
    public function testRedirectedPushIsRejectedBeforeTheMenu():void {

        # Start with a valid local checkout
        $this->_checkout();

        # Simulate different fetch and push URLs
        [$status, , $error] = $this->_run(
            [
                PHP_BINARY,
                "bin/CrazyDev"
            ],
            "1\n",
            [
                "REDIRECT"    =>  "https://github.com/example/other.git"
            ]
        );

        # Reject the checkout
        self::assertSame(1, $status);

        # Verify the command checked the remote
        self::assertStringContainsString("as origin", $error);

    }

    /**
     * Test Editing The Subject Before Publishing An Idea
     *
     * @return void
     */
    public function testArrowsEditTheSubjectBeforePublication():void {

        # Prepare the disposable repository and remote
        $this->_checkout();

        # Move to the start, step past T and replace the accented character
        $subject = "Te\u{0301}pic".str_repeat("\e[D", 5)."\e[C\e[3~o";

        # Submit from the middle, enter a multiline body and confirm publication
        $output = $this->_terminalIdea([
            "1. Subject"            =>  $subject."\n",
            "2. Description"        =>  "First line\nSecond line\n\n",
            "3. Branch type"        =>  "\n",
            "4. Uncommitted"        =>  "1\n",
            "Publish this issue"    =>  "y\n"
        ]);

        # Show the corrected subject in the confirmation
        self::assertStringContainsString("Subject      Topic", $output);

        # Keep key sequences out of the issue and preserve the description
        self::assertStringEqualsFile(
            $this->_root."/issue",
            "issue\ncreate\n--title=Topic\n--body=First line\nSecond line\n"
        );

        # Use the same title for the draft pull request
        self::assertStringContainsString("--title=Topic\n", file_get_contents($this->_root."/draft"));

        # Derive the branch name from the edited title
        self::assertSame(self::BRANCH, $this->_git("branch", "--show-current"));

    }

    /**
     * Test Editing Both Ends Of A Wrapped Subject
     *
     * @return void
     */
    public function testHomeAndEndSpanTheWholeSubject():void {

        # Start on the default branch
        $this->_checkout();

        # Exceed the default terminal width
        $text = str_repeat("word ", 18);

        # Add a prefix and suffix then decline to enter a description
        $output = $this->_terminalIdea([
            "1. Subject"        =>  $text."\e[HStart \e[Fend\n",
            "2. Description"    =>  "\n"
        ]);

        # Keep the wrapped text on one logical line
        self::assertStringContainsString("Start ".$text."end", $output);

    }

    /**
     * Test Cancelling An Idea From The Subject
     *
     * @param string $keys Clear the title or press Escape
     * @return void
     */
    #[TestWith([
        "É\e[D\e[3~\n"
    ])]
    #[TestWith([
        "Draft\e"
    ])]
    public function testCancellingTheSubjectStopsBeforeTheDescription(string $keys):void {

        # Start on the default branch
        $this->_checkout();

        # Cancel before supplying any other answers
        $output = $this->_terminalIdea([
            "1. Subject"    =>  $keys
        ]);

        # Confirm cancellation
        self::assertStringContainsString("Cancelled.", $output);

        # Stop before the description
        self::assertStringNotContainsString("2. Description", $output);

        # Leave the issue unpublished
        self::assertFileDoesNotExist($this->_root."/issue");

        # Stay on the original branch
        self::assertSame("main", $this->_git("branch", "--show-current"));

    }

    /**
     * Test Cancellation Before A Stash
     *
     * @return void
     */
    public function testDecliningPublicationLeavesTheCheckoutUntouched():void {

        # Leave the command untracked on main
        $this->_checkout();

        # Select Stash then decline publication
        $output = $this->_menu(self::IDEA."2\nn\n0\n");

        # Verify the command reached the publication decision
        self::assertStringContainsString("Publish this issue", $output);

        # Preserve the source branch
        self::assertSame("main", $this->_git("branch", "--show-current"));

        # Preserve the untracked command
        self::assertSame(
            "?? bin/CrazyDev",
            $this->_git("status", "--porcelain", "-uall")
        );

        # Prevent any stash mutation before consent
        self::assertSame("", $this->_git("stash", "list"));

        # Prevent issue creation
        self::assertFileDoesNotExist($this->_root."/issue");

    }

    /**
     * Test Moving Existing Work And Saving It Separately
     *
     * @return void
     */
    public function testMoveKeepsEditsLocalUntilSave():void {

        # Prepare a checkout with the untracked command
        $this->_checkout();

        # Stage an unrelated change
        file_put_contents($this->_repo."/notes", "staged\n");

        # Record the initial version
        $this->_git("add", "notes");

        # Leave another edit unstaged
        file_put_contents($this->_repo."/notes", "working\n");

        # Move the edits and approve only issue and draft creation
        $output = $this->_menu(self::IDEA."1\ny\n0\n");

        # Show the link returned by the draft creation command
        self::assertStringContainsString("PR #50   https://github.com/kekefreedog/CrazyPHP/pull/50", $output);

        # Verify line trimming and the double Enter terminator
        self::assertSame(
            "issue\ncreate\n--title=Topic\n--body=First line\nSecond line\n",
            file_get_contents($this->_root."/issue")
        );

        # Check the draft destination
        $draft = file_get_contents($this->_root."/draft");

        # Preserve the draft state and branch link
        self::assertStringContainsString(
            "--draft\n--base\nmain\n--head=".self::BRANCH,
            $draft
        );

        # Keep the automatic issue closure reference
        self::assertStringContainsString("Closes #42", $draft);

        # Switch to the generated issue branch
        self::assertSame(self::BRANCH, $this->_git("branch", "--show-current"));

        # Require a single starter commit directly on main
        self::assertSame(
            $this->_git("rev-parse", "main"),
            $this->_git("rev-parse", "HEAD^")
        );

        # Confirm the remote received the starter commit
        self::assertSame($this->_git("rev-parse", "HEAD"), $this->_remoteHead());

        # Exclude every local edit from the starter commit
        self::assertSame(
            "",
            $this->_git(
                "diff",
                "--name-only",
                "main",
                "HEAD"
            )
        );

        # Preserve the index
        self::assertSame("staged", $this->_git("show", ":notes"));

        # Preserve the separate working copy
        self::assertStringEqualsFile($this->_repo."/notes", "working\n");

        # Approve staging, checks, diff review and publication
        $output = $this->_menu("3\ny\ny\ny\nImplement CrazyDev\ny\n0\n");

        # Show the patch for the staged command
        self::assertStringContainsString("diff --git a/bin/CrazyDev b/bin/CrazyDev", $output);

        # Require the full test sequence
        self::assertSame(
            "composer analyse\ncomposer test\nnpm test\n",
            file_get_contents($this->_root."/checks")
        );

        # Check the resulting commit
        self::assertSame("Implement CrazyDev", $this->_git("log", "-1", "--format=%s"));

        # Verify the pushed commit includes the command itself
        self::assertSame(
            $this->_git("hash-object", "bin/CrazyDev"),
            $this->_git("rev-parse", $this->_remoteHead().":bin/CrazyDev")
        );

        # Verify main still points at the original commit
        self::assertSame($this->_git("rev-parse", "main"), $this->_remoteHead("main"));

    }

    /**
     * Test Standalone Checks
     *
     * @return void
     */
    public function testRunTestsChecksPhpAndFrontendWithoutSaving():void {

        # Start with uncommitted changes
        $this->_checkout();

        # Run checks independently of Save and Finish
        $output = $this->_menu("4\ny\n0\n");

        # Confirm that the simulated commands accepted their environments
        self::assertStringContainsString("Local checks passed", $output);

        # Verify that the frontend checks ran last
        self::assertSame(
            "composer analyse\ncomposer test\nnpm test\n",
            file_get_contents($this->_root."/checks")
        );

        # Preserve the untracked command
        self::assertSame(
            "?? bin/CrazyDev",
            $this->_git("status", "--porcelain", "-uall")
        );

        # Avoid contacting GitHub from main
        self::assertStringNotContainsString("gh ", file_get_contents($this->_root."/calls"));

    }

    /**
     * Test Resume Filtering
     *
     * @return void
     */
    public function testResumeOffersOnlyLocalPullsWithOpenIssues():void {

        # Prepare the repository
        $this->_checkout();

        # Display the linked PR list and go back
        $output = $this->_menu("2\n0\n0\n");

        # Show the open issue and its draft
        self::assertStringContainsString("#42 · PR #50", $output);

        # Hide unlinked PRs, closed issues and forks
        self::assertDoesNotMatchRegularExpression("/PR #5[123]\\b/", $output);

    }

    /**
     * Test Resume Ordering For The Active GitHub Account
     *
     * @return void
     */
    public function testResumePrioritizesIssuesOpenedByTheViewer():void {

        # Prepare a linked branch behind another contributor's newer PR
        $this->_checkoutIssue();

        # Select the first entry and then inspect the repository dashboard
        $output = $this->_menu("2\n1\n6\n0\n");

        # Keep recent updates first within the viewer's group and include shared PRs
        self::assertMatchesRegularExpression(
            "/1\\. ● #42 · PR #50.*2\\. #45, #46 · PR #54.*3\\. #41 · PR #49/s",
            $output
        );

        # Verify the selection matches the reordered row
        self::assertStringContainsString(" #42 Topic", $output);

        # Preserve the original update order in Repository status
        self::assertMatchesRegularExpression("/Compared with local origin.*PR #49.*PR #50.*PR #54/s", $output);

    }

    /**
     * Test Skipping Optional Steps
     *
     * @param string $action Save or Finish
     * @param string $answer No or Enter for both optional prompts
     * @return void
     */
    #[TestWith([
        "3",
        "n"
    ])]
    #[TestWith([
        "5",
        "No"
    ])]
    #[TestWith([
        "3",
        ""
    ])]
    public function testSkippingLocalChecksContinuesToPublication(string $action, string $answer):void {

        # Prepare a linked branch with pending work
        $this->_checkoutIssue();

        # Skip both checks and accept the suggested message before approving publication
        $output = $this->_menu("$action\ny\n$answer\n$answer\n\ny\n0\n");

        # Identify local checks as optional
        self::assertStringContainsString("Run PHPStan, PHPUnit and npm tests locally? ✅ (Optional) [y/n]", $output);

        # Identify staged review as optional
        self::assertStringContainsString("Review the staged diff? ✅ (Optional) [y/n]", $output);

        # Omit the full patch when review is declined
        self::assertStringNotContainsString("diff --git a/bin/CrazyDev b/bin/CrazyDev", $output);

        # Preview the default message using the issue title
        self::assertStringContainsString("Commit message (Optional) [Commit for Topic]", $output);

        # Distinguish skipped checks from a passing suite
        self::assertStringContainsString("Local checks skipped", $output);

        # Avoid starting any local runner
        self::assertFileDoesNotExist($this->_root."/checks");

        # Confirm Enter used the suggested message and continued to publication
        self::assertSame(
            "Commit for Topic",
            $this->_git(
                "log",
                "-1",
                "--format=%s",
                $this->_remoteHead()
            )
        );

        # Return to main only when finishing
        self::assertSame(
            $action === "5"
                ? "main"
                : self::BRANCH,
            $this->_git("branch", "--show-current")
        );

    }

    /**
     * Test Manual Review Through The Pull Request Link
     *
     * @return void
     */
    public function testFinishShowsLinkAndReturnsToMainWithoutWaitingForApproval():void {

        # Prepare a linked draft with pending checks
        $this->_checkoutIssue();

        # Simulate work previously stashed for main
        file_put_contents($this->_repo."/composer.json", "\n", FILE_APPEND);

        # Keep the saved work available for manual restoration
        $this->_git("stash", "push", "-m", "bin/CrazyDev main");

        # Approve the push and provide no further answers
        $output = $this->_menu("5\ny\nn\nn\n\ny\n");

        # Show the public URL and switch without another prompt
        self::assertStringContainsString(
            "https://github.com/kekefreedog/CrazyPHP/pull/50\n Back on main.",
            $output
        );

        # Leave draft status, approval, checks and merging to GitHub
        self::assertStringNotContainsString("gh pr ", file_get_contents($this->_root."/calls"));

        # Confirm the actual checkout
        self::assertSame("main", $this->_git("branch", "--show-current"));

        # Leave the issue commit on its own branch
        self::assertNotSame($this->_remoteHead(), $this->_git("rev-parse", "HEAD"));

        # Match the fetched main branch
        self::assertSame($this->_remoteHead("main"), $this->_git("rev-parse", "HEAD"));

        # Preserve the main stash without restoring it
        self::assertStringContainsString("bin/CrazyDev main", $this->_git("stash", "list"));

    }

    /**
     * Test Finishing Before GitHub Reports The Pushed Commit
     *
     * @return void
     */
    public function testFinishReturnsToMainWhenGitHubStillReportsThePreviousHead():void {

        # Prepare a linked draft with a pending change
        $this->_checkoutIssue();

        # Remember the original pull request head
        $before = $this->_remoteHead();

        # Keep GitHub reporting the previous commit after the push
        file_put_contents($this->_root."/stale-head", $before);

        # Approve the push without providing any further answers
        $output = $this->_menu("5\ny\nn\nn\n\ny\n");

        # Confirm that the push advanced the issue branch
        self::assertNotSame($before, $this->_remoteHead());

        # Show the linked PR before returning to main
        self::assertStringContainsString(
            "https://github.com/kekefreedog/CrazyPHP/pull/50\n Back on main.",
            $output
        );

        # Verify the actual checkout
        self::assertSame("main", $this->_git("branch", "--show-current"));

    }

    /**
     * Test The Review Link When New Work Prevents A Branch Switch
     *
     * @return void
     */
    public function testFinishShowsLinkAndPreservesEditsMadeDuringPush():void {

        # Prepare a linked draft with a pending change
        $this->_checkoutIssue();

        # Simulate another edit after the commit has been approved
        $this->_tool("pre-push", "printf 'new work' > notes");

        # Enable the hook only in the disposable checkout
        $this->_git("config", "core.hooksPath", $this->_root."/tools");

        # Finish and publish the approved commit
        $output = $this->_menu("5\ny\nn\nn\n\ny\n");

        # Keep the review link visible even when the switch is unsafe
        self::assertStringContainsString("https://github.com/kekefreedog/CrazyPHP/pull/50", $output);

        # Keep the new edit on the issue branch
        self::assertSame(self::BRANCH, $this->_git("branch", "--show-current"));

        # Preserve its contents outside the published commit
        self::assertStringEqualsFile($this->_repo."/notes", "new work");

    }

    /**
     * Test Recovery After A Manual Merge
     *
     * @return void
     */
    public function testFinishRecoversAfterManualMergeWithDeletedRemoteBranch():void {

        # Prepare a branch already merged outside CrazyDev
        $this->_mergedIssue();

        # Protect edits made while waiting
        file_put_contents($this->_repo."/notes", "new work");

        # Retry without approving any further work
        $this->_menu("5\n0\n");

        # Keep the new work on its original branch
        self::assertSame(self::BRANCH, $this->_git("branch", "--show-current"));

        # Verify that Finish preserved the edits
        self::assertStringEqualsFile($this->_repo."/notes", "new work");

        # Put the pending work aside before retrying
        $this->_git("stash", "push", "--include-untracked");

        # Complete only the local checkout
        $output = $this->_menu("5\n0\n");

        # Check the verified issue closure
        self::assertStringContainsString("Issue #42 closed.", $output);

        # Verify the actual checkout
        self::assertSame("main", $this->_git("branch", "--show-current"));

        # Verify the squash commit reached main
        self::assertSame($this->_remoteHead("main"), $this->_git("rev-parse", "HEAD"));

        # Never submit a merge from the command
        self::assertStringNotContainsString("gh pr merge", file_get_contents($this->_root."/calls"));

    }

    /**
     * Test New Commits After A Merge
     *
     * @return void
     */
    public function testFinishKeepsLocalCommitsAddedAfterMerge():void {

        # Prepare a manually merged issue branch
        $this->_mergedIssue();

        # Commit new work before retrying
        $this->_git("commit", "--allow-empty", "-m", "New local work");

        # Retry after GitHub has reported the older commit as merged
        $this->_menu("5\n0\n");

        # Keep the newer commit checked out
        self::assertSame(self::BRANCH, $this->_git("branch", "--show-current"));

        # Preserve the new commit message
        self::assertSame("New local work", $this->_git("log", "-1", "--format=%s"));

        # Require a real lookup of the previous merge
        self::assertStringContainsString("gh pr list", file_get_contents($this->_root."/calls"));

    }

    /**
     * Test Invalid Input At The Local Checks Prompt
     *
     * @return void
     */
    public function testInvalidAnswerCannotSkipLocalChecks():void {

        # Prepare a linked branch with pending work
        $this->_checkoutIssue();

        # Remember the latest published commit
        $before = $this->_remoteHead();

        # Provide enough answers to commit if the prompt accidentally permits a skip
        $output = $this->_menu("3\ny\nmaybe\nn\nUnexpected commit\ny\n0\n");

        # Confirm the prompt was reached
        self::assertStringContainsString("Run PHPStan", $output);

        # Leave the runners idle
        self::assertFileDoesNotExist($this->_root."/checks");

        # Keep the staged work uncommitted
        self::assertSame($before, $this->_git("rev-parse", "HEAD"));

    }

    /**
     * Test Failed Checks During Finish
     *
     * @param string $failure Command that fails
     * @param string $expected Ordered checks before the failure
     * @return void
     */
    #[TestWith([
        "composer analyse",
        "composer analyse\n"
    ])]
    #[TestWith([
        "composer test",
        "composer analyse\ncomposer test\n"
    ])]
    #[TestWith([
        "npm test",
        "composer analyse\ncomposer test\nnpm test\n"
    ])]
    public function testFailedChecksPreventCommitPushAndMerge(string $failure, string $expected):void {

        # Prepare a linked branch with pending work
        $this->_checkoutIssue();

        # Capture the original commit
        $before = $this->_remoteHead();

        # Supply positive answers even after the expected failure
        $this->_menu("5\ny\ny\nn\nShould never commit\ny\ny\ny\n0\n", $failure);

        # Stop on the first failure
        self::assertSame($expected, file_get_contents($this->_root."/checks"));

        # Prevent a local commit
        self::assertSame($before, $this->_git("rev-parse", "HEAD"));

        # Prevent publication
        self::assertSame($before, $this->_remoteHead());

        # Keep the pull request untouched
        self::assertStringNotContainsString(
            "gh pr ",
            file_get_contents($this->_root."/calls")
        );

    }

    /** Private Methods
     ******************************************************
     */

    /**
     * Install An Offline Tool
     *
     * @param string $name Tool name
     * @param string $body Shell fixture
     * @return void
     */
    private function _tool(string $name, string $body):void {

        # Locate the test executable
        $path = $this->_root."/tools/".$name;

        # Stop on missing arguments or unexpected command errors
        file_put_contents($path, "#!/bin/sh\nset -eu\n".$body."\n");

        # Allow only the test user to execute it
        chmod($path, 0700);

    }

    /**
     * Create A Local Repository And Bare Remote
     *
     * @return void
     */
    private function _checkout():void {

        # Prepare the remote repository
        $this->_git(
            "init",
            "--bare",
            "-b",
            "main",
            $this->_root."/origin.git"
        );

        # Initialize the working copy
        $this->_git("init", "-b", "main");

        # Connect Git exclusively to the disposable remote
        $this->_git(
            "remote",
            "add",
            "origin",
            $this->_root."/origin.git"
        );

        # Prepare the pull request template
        mkdir($this->_repo."/.github");

        # Provide the template used for drafts
        copy(
            dirname(__DIR__, 3)."/.github/pull_request_template.md",
            $this->_repo."/.github/pull_request_template.md"
        );

        # Leave the developer command untracked
        $this->_git("add", "composer.json", ".github");

        # Establish the common base
        $this->_git("commit", "-m", "Initial commit");

        # Populate the local main ref
        $this->_git("push", "origin", "main");

    }

    /**
     * Prepare The Linked Issue Branch
     *
     * @return void
     */
    private function _checkoutIssue():void {

        # Prepare the isolated checkout
        $this->_checkout();

        # Create the branch in the temporary repository
        $this->_git("switch", "-c", self::BRANCH);

        # Give the local remote the same starting point
        $this->_git("push", "origin", self::BRANCH);

    }

    /**
     * Simulate A Manual Squash Merge In The Disposable Remote
     *
     * @return void
     */
    private function _mergedIssue():void {

        # Prepare and publish a change on the issue branch
        $this->_checkoutIssue();

        # Save without switching away from the branch
        $this->_menu("3\ny\nn\nn\n\ny\n0\n");

        # Keep the original PR head available to the GitHub fixture
        $head = $this->_remoteHead();

        # Record the published commit before removing its branch name
        file_put_contents($this->_root."/merged", $head);

        # Locate the disposable bare repository
        $remote = $this->_root."/origin.git";

        # Create a distinct squash commit from the published tree
        $merge = $this->_git(
            "-C",
            $remote,
            "commit-tree",
            "$head^{tree}",
            "-p",
            "main",
            "-m",
            "Topic (#50)"
        );

        # Advance only the disposable main branch
        $this->_git("-C", $remote, "update-ref", "refs/heads/main", $merge);

        # Simulate the remote branch disappearing after merge
        $this->_git("-C", $remote, "branch", "-m", self::BRANCH, "archived");

    }

    /**
     * Read A Commit From The Bare Remote
     *
     * @param string $branch Remote branch
     * @return string
     */
    private function _remoteHead(string $branch = self::BRANCH):string {

        # Resolve the actual remote ref independently of the tracking branch
        $result = $this->_git(
            "-C",
            $this->_root."/origin.git",
            "rev-parse",
            $branch
        );

        # Return the remote commit
        return $result;

    }

    /**
     * Run Git In The Test Repository
     *
     * @param string ...$arguments Git arguments
     * @return string
     */
    private function _git(string ...$arguments):string {

        # Prepare command output
        $result = "";

        # Use the same Git environment as CrazyDev
        [$status, $output, $error] = $this->_run(
            [
                "git",
                ...$arguments
            ]
        );

        # Surface fixture errors immediately
        self::assertSame(0, $status, $error);

        # Preserve leading spaces in porcelain status
        $result = rtrim($output, "\r\n");

        # Return Git output
        return $result;

    }

    /**
     * Run The Menu With Scripted Input
     *
     * @param string $input Menu selections and answers
     * @param string $failure Optional failing test command
     * @return string
     */
    private function _menu(string $input, string $failure = ""):string {

        # Prepare the terminal output
        $result = "";

        # Run the standalone script with no application bootstrap
        [$status, $result, $error] = $this->_run(
            [
                PHP_BINARY,
                "bin/CrazyDev"
            ],
            $input,
            [
                "FAIL_CHECK"    =>  $failure
            ]
        );

        # Require a normal return to the menu
        self::assertSame(0, $status, $error);

        # Return the menu transcript
        return $result;

    }

    /**
     * Start An Idea In A Pseudo-Terminal
     *
     * @param array<string, string> $answers Keystrokes keyed by prompt
     * @return string
     */
    private function _terminalIdea(array $answers):string {

        # Prepare the terminal transcript
        $result = "";

        # Allow the command to configure only the disposable terminal
        $this->_tool("stty", 'PATH="$GIT_PATH" exec stty "$@"');

        # Connect both input and output to the same terminal
        $process = proc_open(
            [
                PHP_BINARY,
                "bin/CrazyDev"
            ],
            array_fill(
                0,
                3,
                [
                    "pty"
                ]
            ),
            $pipes,
            $this->_repo,
            $this->_environment() + [
                "TERM"    =>  "xterm"
            ]
        );

        # Require a running command
        self::assertIsResource($process);

        # Accept the first action and exit when the menu returns
        $prompts = [
            "Action"     =>  "\n",
            ...$answers,
            "0. Exit"    =>  "0\n"
        ];

        # Match each prompt only after the previous answer
        $offset = 0;

        # Wait only for output
        $write = $except = null;

        # Drain the terminal until the command exits
        while(true){

            # Reset the stream set after each read
            $read = [
                $pipes[1]
            ];

            # Bound the wait if a prompt consumes an unexpected key
            if(!stream_select($read, $write, $except, 10)){

                # Stop the stalled command
                proc_terminate($process);

                # Release its terminal
                proc_close($process);

                # Show the last prompt
                self::fail("CrazyDev stopped responding. ".$result);

            }

            # Treat Linux EIO on closing the slave as end of input
            $chunk = @fread($pipes[1], 8192);

            # Stop when the terminal closes
            if(
                $chunk === false ||
                $chunk === ""
            ){

                # Finish reading
                break;

            }

            # Preserve the complete transcript
            $result .= $chunk;

            # Wait for the next prompt before sending more input
            $prompt = array_key_first($prompts);

            # Allow the prompt to span multiple reads
            if(
                $prompt !== null &&
                strpos($result, $prompt, $offset) !== false
            ){

                # Send only the keys for this prompt
                fwrite($pipes[0], array_shift($prompts));

                # Ignore earlier menu rows when matching the next prompt
                $offset = strlen($result);

            }

        }

        # Require a clean exit from the menu
        self::assertSame(0, proc_close($process), $result);

        # Verify the full interaction took place
        self::assertSame([], $prompts, $result);

        # Return the terminal output
        return $result;

    }

    /**
     * Isolate Git Configuration And Credentials From The Host
     *
     * @return array
     */
    private function _environment():array {

        # Limit commands to the test tools and local remote
        $result = [
            "HOME"                       =>  $this->_root,
            "PATH"                       =>  $this->_root."/tools",
            "GIT_PATH"                   =>  getenv("PATH"),
            "GIT_CONFIG_NOSYSTEM"        =>  "1",
            "GIT_CONFIG_GLOBAL"          =>  "/dev/null",
            "GIT_ALLOW_PROTOCOL"         =>  "file",
            "GIT_CEILING_DIRECTORIES"    =>  $this->_root,
            "GIT_AUTHOR_NAME"            =>  "Test",
            "GIT_AUTHOR_EMAIL"           =>  "dev@example.invalid",
            "GIT_COMMITTER_NAME"         =>  "Test",
            "GIT_COMMITTER_EMAIL"        =>  "dev@example.invalid",
            "GH_TOKEN"                   =>  "fixture",
            "GITHUB_TOKEN"               =>  "fixture",
            "GH_ENTERPRISE_TOKEN"        =>  "fixture",
            "GITHUB_ENTERPRISE_TOKEN"    =>  "fixture"
        ];

        # Return the isolated environment
        return $result;

    }

    /**
     * Run An Isolated Process
     *
     * @param array $command Executable and arguments
     * @param string $input Standard input
     * @param array $environment Scenario overrides
     * @return array
     */
    private function _run(array $command, string $input = "", array $environment = []):array {

        # Prepare the process result
        $result = [];

        # Isolate Git configuration and credentials from the host
        $environment += $this->_environment();

        # Keep process input outside the checkout
        file_put_contents($this->_root."/input", $input);

        # Clear the previous transcript before sharing output with child processes
        file_put_contents($this->_root."/output", "");

        # Clear diagnostics from the previous invocation
        file_put_contents($this->_root."/error", "");

        # Append to shared streams so Git cannot overwrite earlier prompts
        $process = proc_open(
            $command,
            [
                [
                    "file",
                    $this->_root."/input",
                    "r"
                ],
                [
                    "file",
                    $this->_root."/output",
                    "a"
                ],
                [
                    "file",
                    $this->_root."/error",
                    "a"
                ]
            ],
            $pipes,
            $this->_repo,
            $environment
        );

        # Require successful process startup
        self::assertIsResource($process);

        # Read both streams after the command exits
        $result = [
            proc_close($process),
            file_get_contents($this->_root."/output"),
            file_get_contents($this->_root."/error")
        ];

        # Return status, standard output and diagnostics
        return $result;

    }

}
