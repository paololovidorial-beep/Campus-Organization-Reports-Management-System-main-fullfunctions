<x-app-layout>
    <div class="space-y-5">
        <header>
            <h1 class="text-2xl font-bold text-gray-900">OrgTrack FAQ</h1>
            <p class="mt-1 text-sm text-gray-500">Campus Organization Reports Management System</p>
        </header>

        @if($isAdmin)
            <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm" x-data="{ query: '' }">
                <h2 class="text-lg font-bold text-gray-900">For Admins</h2>
                <div class="mt-3">
                    <label for="admin-faq-search" class="sr-only">Search admin FAQs</label>
                    <input id="admin-faq-search" type="text" x-model.debounce.150ms="query" placeholder="Search FAQs..." class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500">
                </div>
                <div class="mt-3 divide-y divide-gray-100">
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I monitor GPOA progress per organization?</summary>
                        <p class="mt-2 text-sm text-gray-600">Use the <a class="text-amber-700 hover:underline" href="{{ route('admin.dashboard') }}">Monitoring Dashboard</a> to compare planned activities and completion progress by organization. Open <a class="text-amber-700 hover:underline" href="{{ route('admin.gpoa.index') }}">GPOA Monitoring</a> to find an organization’s submitted plans and their activities.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How does Activity Monitoring work, and what do the status filters mean?</summary>
                        <p class="mt-2 text-sm text-gray-600">Each planned activity is tracked by its signed communication letter and narrative report. Pending means the letter is missing or its request was rejected; Ongoing means the letter is present but the narrative report is missing, awaiting review, or needs revision; Completed means the report has been approved. Late: Narrative report missing after the deadline. Filter by organization, category, college, term, school year, search text, or status (including Late).</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I review a communication letter or narrative report?</summary>
                        <p class="mt-2 text-sm text-gray-600">Open the <a class="text-amber-700 hover:underline" href="{{ route('activity-reports.review.index') }}">Accomplishment Report Review Queue</a>. The assigned Adviser reviews first, followed by the Dean and OSDW Head. Reviewers can inspect the narrative report, photos, and attendance sheet; return the report with feedback; and the OSDW Head records final acceptance or rejection.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I manage accreditation cycles and evaluate organization performance?</summary>
                        <p class="mt-2 text-sm text-gray-600">Open <a class="text-amber-700 hover:underline" href="{{ route('admin.accreditation.index') }}">Accreditation Setup</a> to configure an academic-year cycle, deadlines, scoring thresholds, and its criteria. Submissions are reviewed by the assigned Adviser, then the college Dean, and finally the OSDW Head. Use <a class="text-amber-700 hover:underline" href="{{ route('admin.accreditation.reports') }}">Accreditation Reports</a> for college and institution-level compliance summaries.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I record a monitoring result?</summary>
                        <p class="mt-2 text-sm text-gray-600">In the activity row in <a class="text-amber-700 hover:underline" href="{{ route('admin.activities') }}">Activity Monitoring</a>, choose Add remark or Edit remark, select Aligned, Partially Aligned, or Not Aligned, and optionally add notes. Saving creates or updates one monitoring record for that planned activity; it does not change the activity status.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I check an organization’s storage usage?</summary>
                        <p class="mt-2 text-sm text-gray-600">Open <a class="text-amber-700 hover:underline" href="{{ route('admin.maintenance.index') }}">System Maintenance</a> to review database and storage usage, including organization-level usage and limits.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I view Activity Logs for auditing?</summary>
                        <p class="mt-2 text-sm text-gray-600">Open <a class="text-amber-700 hover:underline" href="{{ route('admin.activity-logs.index') }}">Activity Logs</a> to search and filter recorded actions.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I generate Summary Reports across organizations?</summary>
                        <p class="mt-2 text-sm text-gray-600">Open <a class="text-amber-700 hover:underline" href="{{ route('admin.summary-report') }}">Activity Overview Report</a> to review cross-organization activity summaries. Filter by term, organization, category, or date range, then export a PDF or spreadsheet.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How are submission deadline reminders delivered?</summary>
                        <p class="mt-2 text-sm text-gray-600">The scheduled reminder task creates in-app notifications 7, 3, and 1 day before configured document and accreditation deadlines, and again on the due date. Configure the Laravel scheduler to run every minute so its daily 8:00 AM task can execute.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I restore from a backup?</summary>
                        <p class="mt-2 text-sm text-gray-600">Open <a class="text-amber-700 hover:underline" href="{{ route('admin.backups.index') }}">Backup &amp; Restore</a>, choose an existing archive or upload a ZIP, and type RESTORE to confirm. The system creates a pre-restore backup before applying it.</p>
                    </details>
                </div>
            </section>
        @else
            <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm" x-data="{ query: '' }">
                <h2 class="text-lg font-bold text-gray-900">For Users</h2>
                <div class="mt-3">
                    <label for="user-faq-search" class="sr-only">Search user FAQs</label>
                    <input id="user-faq-search" type="text" x-model.debounce.150ms="query" placeholder="Search FAQs..." class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-sky-500 focus:outline-none focus:ring-1 focus:ring-sky-500">
                </div>
                <div class="mt-3 divide-y divide-gray-100">
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How does GPOA monitoring work?</summary>
                        <p class="mt-2 text-sm text-gray-600">The system tracks every planned activity under your approved GPOA as Activity #1, #2, #3, and so on, ordered by date. Each activity requires a signed communication letter and an accomplishment report. The <a class="text-amber-700 hover:underline" href="{{ route('activity-monitor.index') }}">Activity Monitor</a> shows each activity’s status and an overall progress bar.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">What do Pending, Ongoing and Completed mean?</summary>
                        <p class="mt-2 text-sm text-gray-600"><strong class="text-amber-700">Pending</strong> means the signed communication letter has not been uploaded, or the activity request was rejected and the letter must be submitted again. <strong class="text-sky-700">Ongoing</strong> means the letter is uploaded but the accomplishment report is missing, under review, or returned for revision. <strong class="text-green-700">Completed</strong> means the report has been accepted by OSDW. The <strong class="text-red-700">Late</strong> flag means the report is missing after its deadline.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How is my overall GPOA progress calculated?</summary>
                        <p class="mt-2 text-sm text-gray-600">Progress is Completed activities divided by total planned activities. The <a class="text-amber-700 hover:underline" href="{{ route('activity-monitor.index') }}">Activity Monitor</a> shows the percentage and counts of Completed, Ongoing, and Pending activities.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I submit a communication letter?</summary>
                        <p class="mt-2 text-sm text-gray-600">Open the activity and upload the signed letter as a PDF, then tick the confirmation that it is signed. Creating the letter inside the system is not available.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I submit the narrative report?</summary>
                        <p class="mt-2 text-sm text-gray-600">Open the activity and either upload a PDF or write the report in the system to generate a PDF. You may attach an attendance sheet and up to 10 supporting photos. The Adviser reviews first, then the Dean and OSDW Head. If the report is returned, follow the reviewer feedback and resubmit it; accepted reports are locked.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">What is a GPOA, and how do I submit or update it?</summary>
                        <p class="mt-2 text-sm text-gray-600">A General Plan of Action (GPOA) records your organization’s planned activities for a term and school year. Save incomplete work as a draft, then submit it when complete. The Adviser reviews first, followed by the Dean and the OSDW Head. If it is returned, use the reviewer’s remarks to revise and resubmit; each submitted version and review decision remains in the history. An approved GPOA is locked.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I submit annual accreditation evidence?</summary>
                        <p class="mt-2 text-sm text-gray-600">When OSDW opens an accreditation cycle, go to <a class="text-amber-700 hover:underline" href="{{ route('accreditation.index') }}">Accreditation</a>, choose your organization, and save evidence for each listed requirement. Required items need a supporting file before submission. Track Adviser, Dean, and OSDW review status, feedback, scores, and version history from the submission record.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I submit an Activity Request?</summary>
                        <p class="mt-2 text-sm text-gray-600">After your GPOA is approved, open <a class="text-amber-700 hover:underline" href="{{ route('activity-requests.create') }}">Request Activity</a>, choose a planned activity, and enter its details, schedule, venue, and required planning information. The Adviser reviews first, followed by the Dean and the OSDW Head. Track the review status and remarks from the request details. Upload the signed communication letter separately from the activity details.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">What is Program Flow, and does it use a time picker?</summary>
                        <p class="mt-2 text-sm text-gray-600">Program Flow is an optional schedule with a time, program item, and person in charge for each row. Enter row times in its Time field; the separate activity start and end time fields use your browser’s time picker. You can add or remove rows.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">Does the system check if my chosen venue is available?</summary>
                        <p class="mt-2 text-sm text-gray-600">Yes. The system checks other non-cancelled requests for overlapping dates and times at that venue and blocks a conflict. Venue labels are <strong>Available</strong> when there is no reservation, <strong>Reserved</strong> for a future reservation, and <strong>Scheduled</strong> for an activity happening now.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I see activities on the calendar?</summary>
                        <p class="mt-2 text-sm text-gray-600">Open the <a class="text-amber-700 hover:underline" href="{{ route('activities.calendar') }}">Activity Calendar</a> to view your organization’s activities by month and optionally filter by venue. Calendar events show their current monitoring status.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I receive submission deadline reminders?</summary>
                        <p class="mt-2 text-sm text-gray-600">Configured document and accreditation deadlines generate in-app reminders 7, 3, and 1 day before they are due, and on the due date. Open Notifications from the application navigation to review them.</p>
                    </details>
                    @if(auth()->user()->isDean())
                        <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                            <summary class="cursor-pointer font-semibold text-gray-800">How do I export an activity report for my college?</summary>
                            <p class="mt-2 text-sm text-gray-600">Open the <a class="text-amber-700 hover:underline" href="{{ route('reports.college-summary') }}">College Activity Report</a> to filter activity progress by academic year, term, category, status, or date range. Download the report as CSV; it only includes organizations in your assigned college scope.</p>
                        </details>
                    @endif
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">Can I submit a Summary Report?</summary>
                        <p class="mt-2 text-sm text-gray-600">There is no user Summary Report page in the current system. The Activity Overview Report is an admin report; use Activity Monitor to check your own planned-activity progress.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">How do I back up my organization’s data?</summary>
                        <p class="mt-2 text-sm text-gray-600">Open <a class="text-amber-700 hover:underline" href="{{ route('my-backup.index') }}">My Data Backup</a> and generate an export. When it is ready, download it from your backup list.</p>
                    </details>
                    <details class="py-3" x-show="!query || $el.querySelector('summary').textContent.toLowerCase().includes(query.toLowerCase())">
                        <summary class="cursor-pointer font-semibold text-gray-800">What should I do if my GPOA or Activity Request is rejected?</summary>
                        <p class="mt-2 text-sm text-gray-600">Read the reviewer remarks in the submission history. If an Activity Request is returned, revise and resubmit it from the request details. A final rejection cannot be resubmitted; contact the reviewing campus office for guidance.</p>
                    </details>
                </div>
            </section>
        @endif
    </div>
</x-app-layout>
