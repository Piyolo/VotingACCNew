<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

$root = dirname(__DIR__);
$source = file_get_contents($root . '/admin/dashboard.php');
$styles = file_get_contents($root . '/assets/admin-overrides.css');
$electionsApi = file_get_contents($root . '/admin/api/elections.php');
$smoke = file_get_contents($root . '/tests/http_smoke.ps1');
$failures = 0;

function checkWorkspace(string $name, bool $ok): void
{
    global $failures;
    if ($ok) {
        echo "PASS: {$name}\n";
        return;
    }
    fwrite(STDERR, "FAIL: {$name}\n");
    $failures++;
}

function workspaceFunction(string $source, string $name): string
{
    $start = strpos($source, 'function ' . $name . '(');
    if ($start === false) {
        return '';
    }
    $next = preg_match('/^(?:async\s+)?function\s+/m', $source, $matches, PREG_OFFSET_CAPTURE, $start + 1);
    return substr($source, $start, ($next ? $matches[0][1] : strlen($source)) - $start);
}

function workspaceRule(string $css, string $selector): string
{
    $pattern = '/' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/s';
    return preg_match($pattern, $css, $matches) ? ($matches[1] ?? '') : '';
}

$card = workspaceFunction($source, 'renderElectionCard');
checkWorkspace('ended elections expose no edit action', str_contains($card, "lifecycle !== 'closed'") && str_contains($card, 'Edit details'));
checkWorkspace('unified past-election cloning replaces whole-election duplication', str_contains($source, 'Copy from past election') && str_contains($source, 'function applyElectionClone(') && !str_contains($source, 'Copy past positions') && !str_contains($source, 'Use as template') && !str_contains($source, 'function duplicateElection('));
checkWorkspace('clone sources are terminal elections only', str_contains(workspaceFunction($source, 'electionCloneSources'), "['closed', 'ended', 'archived']") && !str_contains(workspaceFunction($source, 'electionCloneSources'), "'paused'"));
checkWorkspace('clone options default to positions only and candidates lock positions', str_contains(workspaceFunction($source, 'openElectionClonePicker'), 'name: false') && str_contains(workspaceFunction($source, 'openElectionClonePicker'), 'positions: true') && str_contains(workspaceFunction($source, 'openElectionClonePicker'), 'candidates: false') && str_contains(workspaceFunction($source, 'toggleElectionCloneOption'), "option === 'candidates' && checked") && str_contains(workspaceFunction($source, 'toggleElectionCloneOption'), 'electionCloneOptions.positions = true'));
checkWorkspace('clone modal exposes election names positions and candidates', str_contains(workspaceFunction($source, 'electionClonePickerHTML'), 'Election name') && str_contains(workspaceFunction($source, 'electionClonePickerHTML'), 'Positions') && str_contains(workspaceFunction($source, 'electionClonePickerHTML'), 'Candidates') && str_contains(workspaceFunction($source, 'electionClonePickerHTML'), '(Copy)'));
checkWorkspace('clone application confirms overwrites and copies no vote data', str_contains(workspaceFunction($source, 'applyElectionClone'), 'showConfirmModal') && str_contains(workspaceFunction($source, 'applyElectionClone'), 'selectedOrganizations') && !str_contains(workspaceFunction($source, 'applyElectionClone'), 'vote_count'));
checkWorkspace('old position-only cloning implementation is removed', !str_contains($source, 'function applyPositionTemplate(') && !str_contains($source, 'positionTemplateOpen') && !str_contains($styles, '.position-template-picker'));

checkWorkspace('position ordering controls are removed', !str_contains($source, 'Hold and drag to reorder') && !str_contains($source, 'movePosition(') && !str_contains($source, 'commitWizardDragOrder') && !str_contains($source, 'bindWizardRowDrag'));
checkWorkspace('report ordering controls are removed', !str_contains($source, 'moveReportSection(') && !str_contains($source, 'commitReportDragOrder') && !str_contains($source, 'bindReportSectionDrag'));
checkWorkspace('shared drag implementation and styling are removed', !str_contains($source, 'function attachRowDrag(') && !str_contains($styles, '.drag-handle') && !str_contains($styles, '.row-dragging'));
checkWorkspace('position table drops its order column', !str_contains($source, '<th scope="col">Order</th>'));
checkWorkspace('report picker keeps selection without reorder copy', str_contains($source, 'reportSelectAll') && str_contains($source, 'toggleReportSection(') && !str_contains($source, 'Drag a row or use the arrows to reorder'));

$setup = workspaceFunction($source, 'renderElectionSetup');
checkWorkspace('setup requires complete selected ballots and no active copy before enabling start', str_contains($setup, 'electionDayIsReady()') && str_contains($setup, 'id="startElectionDayButton"') && str_contains($setup, '!allConfigured || electionCloneApplying'));
checkWorkspace('setup exposes an editable day title and an always-available draft save action', str_contains($setup, 'id="electionDayTitle"') && str_contains($setup, 'electionSetupDraft.title=this.value') && str_contains($setup, 'id="saveElectionDayDraftButton"') && str_contains($setup, 'onclick="saveElectionDayDraft()"') && !str_contains($setup, 'id="saveElectionDayDraftButton" class="btn btn-secondary" disabled'));
checkWorkspace('election day title keeps vertical space above the schedule fields', str_contains(workspaceRule($styles, '#appShell .setup-day-title'), 'margin-bottom: 16px'));
$saveDraft = workspaceFunction($source, 'saveElectionDayDraft');
checkWorkspace('grouped draft save persists incomplete state without requiring readiness or publishing', str_contains($saveDraft, "action: 'save'") && str_contains($saveDraft, 'selectedOrganizations: electionSetupDraft.selectedOrganizations') && str_contains($saveDraft, 'elections: electionSetupDraft.elections') && !str_contains($saveDraft, 'electionDayIsReady()') && !str_contains($saveDraft, 'start_date:'));
checkWorkspace('successful draft saves update the saved snapshot and grouped draft identity', str_contains($saveDraft, 'electionSetupDraft.id =') && str_contains($saveDraft, 'electionSetupOriginalSnapshot =') && str_contains($saveDraft, 'electionDayDrafts ='));
$exitModal = workspaceFunction($source, 'showElectionExitModal');
checkWorkspace('unsaved setup exit offers save discard and keep editing', str_contains($exitModal, "confirmLabel: 'Save as draft'") && str_contains($exitModal, "discardLabel: 'Discard changes'") && str_contains($exitModal, "cancelLabel: 'Keep editing'"));
checkWorkspace('setup cancellation saves only after an explicit save choice', str_contains(workspaceFunction($source, 'cancelElectionSetup'), 'showElectionExitModal()') && str_contains(workspaceFunction($source, 'cancelElectionSetup'), "choice === 'save'") && str_contains(workspaceFunction($source, 'cancelElectionSetup'), 'saveElectionDayDraft()'));
checkWorkspace('top navigation uses the same three-choice election setup exit flow', str_contains(workspaceFunction($source, 'showPanel'), 'showElectionExitModal()') && str_contains(workspaceFunction($source, 'showPanel'), "choice === 'save'"));
checkWorkspace('start action rechecks selected configuration', str_contains(workspaceFunction($source, 'startElectionDay'), 'if (!electionDayIsReady())') && str_contains(workspaceFunction($source, 'startElectionDay'), 'selectedOrganizations'));
checkWorkspace('fresh setup selects every organization by default', str_contains(workspaceFunction($source, 'openCreateElection'), 'selectedOrganizations: setupOrganizations().map') && str_contains(workspaceFunction($source, 'openCreateElection'), 'organization => organization.key'));
checkWorkspace('setup exposes select all and individual organization selection', str_contains($setup, 'id="selectAllOrganizations"') && str_contains($setup, 'toggleSetupOrganization(') && str_contains($setup, 'toggleAllOrganizations(') && str_contains($setup, 'setup-organization-select'));
checkWorkspace('unselected organizations are dimmed and cannot be configured', str_contains($setup, 'unselected') && str_contains($setup, "!selected || blocked ? 'disabled' : ''"));
checkWorkspace('readiness counts selected organizations only', str_contains($setup, 'selectedOrganizations.filter') && str_contains($setup, 'selected ready') && str_contains(workspaceFunction($source, 'electionDayIsReady'), 'selectedOrganizations'));
checkWorkspace('organization selection changes recheck availability and readiness', str_contains(workspaceFunction($source, 'toggleSetupOrganization'), 'selectedOrganizations') && str_contains(workspaceFunction($source, 'toggleSetupOrganization'), 'organizationHasStartedElection') && str_contains(workspaceFunction($source, 'toggleAllOrganizations'), 'selectedOrganizations'));
checkWorkspace('setup exposes one shared editable voting window', !str_contains($setup, 'Voting runs from 8:00 AM to 5:00 PM on the selected date.') && !str_contains($setup, 'Daily voting window') && str_contains($setup, 'id="electionStartTime"') && str_contains($setup, 'id="electionEndTime"'));
checkWorkspace('setup rejects a closing time that is not later than opening', str_contains(workspaceFunction($source, 'startElectionDay'), 'End time must be later than start time.'));
checkWorkspace('setup heading drops the shared-schedule caption', !str_contains($setup, 'One day · one shared schedule'));
checkWorkspace('setup back action uses the shared secondary button theme', str_contains($setup, '<button type="button" class="btn btn-secondary btn-sm" onclick="cancelElectionSetup()">&larr; Election register</button>'));
$compactSetup = substr($styles, (int) strpos($styles, '@media (max-width: 560px)'));
checkWorkspace('phone election setup uses compact heading and schedule spacing', str_contains($compactSetup, '#appShell .setup-heading h2') && str_contains($compactSetup, 'font-size: 26px') && str_contains($compactSetup, '#appShell .setup-schedule .setup-section-heading p') && str_contains($compactSetup, '#appShell .setup-schedule-fields small') && substr_count($compactSetup, 'display: none') >= 2);
$compactTemplate = substr($styles, (int) strpos($styles, '@media (max-width: 900px)'));
checkWorkspace('compact clone controls stack without horizontal overflow', str_contains($compactTemplate, '#appShell .election-clone-fields') && str_contains($compactTemplate, 'grid-template-columns: minmax(0, 1fr)') && str_contains($compactTemplate, '#appShell .election-clone-actions'));
checkWorkspace('setup organization grid includes a selection column', str_contains(workspaceRule($styles, '#appShell .setup-organization'), 'grid-template-columns: 24px 46px minmax(0, 1fr) auto'));
checkWorkspace('unselected organization rows are visibly dimmed', str_contains(workspaceRule($styles, '#appShell .setup-organization.unselected'), 'opacity: 0.55'));
checkWorkspace('setup labels use plain text casing', str_contains(workspaceRule($styles, '#appShell .setup-state'), 'text-transform: none'));
checkWorkspace('organization header actions anchor to the right edge', str_contains(workspaceRule($styles, '#appShell .setup-organizations .setup-section-heading'), 'grid-template-columns: minmax(0, 1fr) auto') && str_contains(workspaceRule($styles, '#appShell .organization-header-actions'), 'justify-content: flex-end'));
checkWorkspace('clone modal uses compact option and action grids', str_contains(workspaceRule($styles, '#appShell .election-clone-options'), 'grid-template-columns: repeat(3, minmax(0, 1fr))') && str_contains(workspaceRule($styles, '#appShell .election-clone-fields'), 'grid-template-columns: minmax(0, 1fr) auto'));
checkWorkspace('clone modal has a wide desktop canvas without leaving the viewport', str_contains(workspaceRule($styles, '#appShell .election-clone-modal'), 'width: min(1120px, calc(100% - 48px))') && str_contains(workspaceRule($styles, '#appShell .election-clone-modal'), 'max-width: none') && str_contains(workspaceRule($styles, '#appShell .election-clone-modal'), 'max-height: calc(100dvh - 32px)'));
checkWorkspace('long ballot names wrap without forcing setup overflow', str_contains(workspaceRule($styles, '#appShell .setup-ballot-summary span'), 'min-width: 0') && str_contains(workspaceRule($styles, '#appShell .setup-ballot-summary span'), 'overflow-wrap: anywhere'));
checkWorkspace('draft cards use a dedicated readable metadata and action layout', str_contains(workspaceRule($styles, '#appShell .draft-card-organizations'), 'min-width: 0') && str_contains(workspaceRule($styles, '#appShell .draft-organization-list'), 'flex-wrap: wrap') && str_contains(workspaceRule($styles, '#appShell .setup-footer-actions'), 'flex-wrap: wrap'));
checkWorkspace('compact setup keeps title and footer actions within the viewport', str_contains($compactSetup, '#appShell .setup-day-title') && str_contains($compactSetup, '#appShell .setup-footer-actions'));

checkWorkspace('draft publication builds ballots only from selected organizations', str_contains(workspaceFunction($electionsApi, 'publishElectionDayDraft'), "foreach (\$state['selectedOrganizations'] as \$key)") && str_contains(workspaceFunction($electionsApi, 'publishElectionDayDraft'), 'Every selected organization needs a ballot') && !str_contains(workspaceFunction($electionsApi, 'publishElectionDayDraft'), '$requiredOrganizations'));
checkWorkspace('selected organizations still receive strict ballot validation', str_contains(workspaceFunction($electionsApi, 'prepareElectionBatch'), 'validatePayload($election, true, $validDepartmentCodes, false)') && str_contains(workspaceFunction($electionsApi, 'prepareElectionBatch'), "'DSG:' . \$department"));
checkWorkspace('single-organization creation cannot bypass election-day setup', !str_contains($electionsApi, 'Create election failed:') && str_contains($electionsApi, 'Use the election day setup to save or start elections.'));
checkWorkspace('supported publication flows share one schedule resolver', substr_count($electionsApi, '$schedule = electionDaySchedule(') === 1);
checkWorkspace('complete batch creation resolves the selected start and end times', str_contains($electionsApi, "(string) (\$input['start_time'] ?? '08:00')") && str_contains($electionsApi, "(string) (\$input['end_time'] ?? '17:00')"));

checkWorkspace('election register loads grouped drafts alongside election records', str_contains(workspaceFunction($source, 'loadElectionList'), '?drafts=1') && str_contains(workspaceFunction($source, 'loadElectionList'), 'electionDayDrafts ='));
checkWorkspace('Draft is the first register lifecycle group', str_contains($source, "const ELECTION_STATUS_ORDER = ['draft', 'ongoing', 'scheduled', 'closed']"));
$draftCard = workspaceFunction($source, 'renderElectionDayDraftCard');
checkWorkspace('consolidated draft cards show title date selected readiness organizations and actions', str_contains($draftCard, 'Date not set') && str_contains($draftCard, 'selected ready') && str_contains($draftCard, 'Included organizations') && str_contains($draftCard, 'Continue setup') && str_contains($draftCard, 'deleteElectionDayDraft('));
checkWorkspace('continuing a draft restores server state and its saved identity', str_contains(workspaceFunction($source, 'openElectionDayDraft'), '?draft_id=') && str_contains(workspaceFunction($source, 'openElectionDayDraft'), 'draft.state') && str_contains(workspaceFunction($source, 'openElectionDayDraft'), 'electionSetupOriginalSnapshot = JSON.stringify(electionSetupDraft)'));
checkWorkspace('grouped draft deletion uses confirmation and removes only after success', str_contains(workspaceFunction($source, 'deleteElectionDayDraft'), 'showConfirmModal') && str_contains(workspaceFunction($source, 'deleteElectionDayDraft'), 'confirm_delete: true') && str_contains(workspaceFunction($source, 'deleteElectionDayDraft'), 'electionDayDrafts ='));
$startDay = workspaceFunction($source, 'startElectionDay');
checkWorkspace('resumed drafts save current edits and publish through the grouped draft route', str_contains($startDay, 'saveElectionDayDraft({quiet: true})') && str_contains($startDay, "action: 'publish'") && str_contains($startDay, 'draft_id: setupDraft.id'));
checkWorkspace('published grouped drafts leave the local draft list only after success', str_contains($startDay, 'electionDayDrafts = electionDayDrafts.filter') && str_contains($startDay, 'result.error'));

$settings = workspaceFunction($source, 'renderSettingsContent');
checkWorkspace('configuration Add actions use plain labels', !str_contains($settings, '+ Add faculty') && !str_contains($settings, '+ Add program'));
checkWorkspace('configuration Add actions sit at the top right of section headers', !str_contains($settings, 'settings-title-row') && substr_count($settings, 'class="settings-heading-actions"') >= 2 && str_contains($settings, 'openAddDepartment()') && str_contains($settings, 'openAddProgram()'));
checkWorkspace('configuration section headings anchor actions at the right', str_contains(workspaceRule($styles, '#appShell .settings-section-heading'), 'grid-template-columns: minmax(0, 1fr) auto') && str_contains(workspaceRule($styles, '#appShell .settings-heading-actions'), 'grid-column: 2') && str_contains(workspaceRule($styles, '#appShell .settings-heading-actions'), 'grid-row: 1'));

checkWorkspace('smoke suite no longer requires removed drag behavior', !str_contains($smoke, 'report sections reorderable by arrows') && !str_contains($smoke, 'shared press-hold drag helper exists') && str_contains($smoke, 'position and report reorder controls are removed'));

if ($failures > 0) {
    fwrite(STDERR, "{$failures} election workspace assertion(s) failed\n");
    exit(1);
}

echo "PASS: election workspace is compact and requires complete setup\n";
