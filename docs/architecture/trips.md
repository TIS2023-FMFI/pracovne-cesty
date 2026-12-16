# Business trips: architecture (stage 2A, as built)

Contents: [1 Purpose](#1-purpose) | [2 Layers and dependencies](#2-layers-and-dependencies) | [3 Class diagrams](#3-class-diagrams) | [4 Sequence diagrams](#4-sequence-diagrams) | [5 Rules and the trip state diagram](#5-rules-and-the-trip-state-diagram) | [6 Persistence](#6-persistence) | [7 Design patterns](#7-design-patterns) | [8 Invariants and pitfalls](#8-invariants-and-pitfalls)

## 1 Purpose

The application plans business trips. A traveller plans a trip, the secretariat confirms it, the traveller files a report after returning, and the secretariat closes the trip or cancels it.

Stage 2A moved the rules of this process out of controllers and templates into a few small classes. Every change of a trip now goes through `TripWorkflow`. It checks the state, saves in one transaction, writes the absences to Pritomnost (the attendance system) and announces the change as an event. Listeners turn events into mails, and a queue sends them.

Source: `src/app` (Services, Enums, Events, Listeners, Jobs, Documents, ViewModels, Support, Http), `src/config/cesty.php`, `src/routes/web.php`.

## 2 Layers and dependencies

```mermaid
flowchart TD
    R["Routes and middleware<br/>routes/web.php"] --> FR["Form requests<br/>Http/Requests"]
    FR --> C["Controllers<br/>Http/Controllers"]
    C --> VM["View models<br/>ViewModels"]
    C --> WF["TripWorkflow<br/>Services"]
    C --> DOC["Documents<br/>Documents"]
    WF --> M["Models and TripState<br/>Models, Enums"]
    WF --> GW["PritomnostGateway"]
    WF --> RS["ExpenseReceiptStore"]
    WF --> EV["Events"]
    EV --> LI["Listeners"]
    LI --> JOB["DeliverMail job"]
    JOB --> Q[("jobs table")]
    GW --> PR[("Pritomnost database")]
    M --> DB[("Application database")]
    SUP["Support: Deadlines,<br/>DocumentSettings, PublicAddress"] -.-> C
    SUP -.-> DOC
```

Who may call whom:

- Routes decide who gets in (login, the permissions and the trip policy: `view` to look, `update` to change). Form requests validate and build a `TripSubmission`. Controllers only translate between HTTP and the workflow.
- Controllers call `TripWorkflow` for every change of a trip. They never write a trip themselves and never write absences. Only the login (`UserController::authenticate`) calls `PritomnostGateway` directly, to take over the account (`syncUser`).
- `TripWorkflow` is the only class that changes the state of a trip. It is the only caller of the gateway for trip absences.
- `PritomnostGateway` is the only place that writes to the Pritomnost database (connection `dochadzka`).
- Events carry the trip and nothing else (one flag in `TripConfirmed`). Listeners may read the trip and dispatch `DeliverMail`. They never change a trip.
- Every change of a trip, its expenses, conference fee and refund, of a user, a functionary, a document setting and an SPP symbol is recorded in `audit_entries` by the trait `RecordsChanges` (model events), in the transaction of the change. Change these models only through an instance: a query update raises no events and leaves no record. Not recorded: passwords, the time of the last login, companions, contributions and receipts. `TripHistory` shows the record on the trip page to whoever processes trips.
- The personal data of a traveller change in their profile (`ProfileController`) or on their card (`PeopleController`), never with a trip. The trip form asks only for what `UserProfile::missingForTrip` names, and `UserProfile::fillIn` writes only into empty columns. `TripPreferences` prefill the form of a new trip. The name, e-mail and password of an account kept by Pritomnost (`PritomnostGateway::keepsAccountOf`) are not changed here.
- The account of somebody who assigns roles is managed only by those who assign roles (`UserPolicy::manage`).
- The official documents are made by `DocumentArchive` and kept in `issued_documents` with their file under `documents/` on the `uploads` disk; a kept one never changes. `DocumentType::offeredFor` decides which a trip has, for the page and the request alike. The trip form is never kept.
- The lists of choices (`Codebook`: means of transport, purposes, countries) are never shortened: an item is hidden (`user_visible`), because older trips refer to it. Slovakia (`Country::HOME`) can be neither renamed nor hidden, the type of a trip follows from it. `Deadlines` come from `document_settings`, otherwise from `config/cesty.php`.
- Texts are written in Slovak in the code, inside `__()`, and translated by `lang/en.json`; `TranslationsTest` fails when a text has no English. `SetLocale` takes the language from `Language::of`: the account, the switch, the browser, Slovak. A mail is written in `User::mailLanguage()` of its recipient. Documents, their file names and what is written to Pritomnost are made inside `Language::SLOVAK->during()`. Screens show `local_name` of a codebook item, documents its `name`.
- `Documents` read the trip and the settings. They never change them.
- `ViewModels` only read. Templates get their choices from them, not from queries.
- `Support` classes are small helpers without workflow logic. `Deadlines` and `PublicAddress` read `config/cesty.php`; `DocumentSettings` reads and stores the `DocumentSetting` records.

## 3 Class diagrams

### 3.1 Workflow

```mermaid
classDiagram
    class TripController {
        +store(StoreTripRequest) RedirectResponse
        +update(UpdateTripRequest, BusinessTrip) RedirectResponse
    }
    class TripStateController {
        +confirm(ConfirmTripRequest, BusinessTrip)
        +cancel(CancelTripRequest, BusinessTrip)
        +requestCancellation(RequestTripCancellationRequest, BusinessTrip)
        +close(BusinessTrip)
    }
    class TripFormRequest {
        <<Form Request>>
        +travellerData() array
        +reimbursement() array
        +conferenceFee() array
    }
    class StoreTripRequest {
        +traveller() User
        +submission() TripSubmission
    }
    class UpdateTripRequest {
        +travellerEdit() TripSubmission
        +travellerReport() TripSubmission
        +correction() TripSubmission
    }
    class ConfirmTripRequest {
        +identifier() string
        +attendanceNumber() string
    }
    class TripSubmission {
        <<Parameter Object>>
        +tripData array
        +expenses array
    }
    class TripWorkflow {
        <<Application Service>>
        +create(User, TripSubmission, User) BusinessTrip
        +edit(BusinessTrip, TripSubmission) AbsenceSync
        +fileReport(BusinessTrip, TripSubmission) AbsenceSync
        +correct(BusinessTrip, TripSubmission, User) AbsenceSync
        +confirm(BusinessTrip, string) AbsenceSync
        +cancel(BusinessTrip, string) AbsenceSync
        +requestCancellation(BusinessTrip, string)
        +close(BusinessTrip)
    }
    class PritomnostGateway {
        <<Gateway>>
        +knows(User) bool
        +recordTripAbsences(BusinessTrip, PritomnostAbsenceConfirmedStatus) AbsenceSync
        +removeTripAbsences(BusinessTrip) AbsenceSync
        +moveTripAbsences(BusinessTrip) AbsenceSync
    }
    class AbsenceSync {
        <<Result Object>>
        +takenDays array
        +failed() bool
        +recordedAbsences() bool
    }
    class TripState {
        <<enumeration>>
        +canBecome(TripState) bool
        +allowsTravellerEdits() bool
        +allowsSecretariatCorrections() bool
    }
    class ExpenseReceiptStore
    class BusinessTrip
    class TripEvent {
        <<Domain Event>>
        TripCreated TripUpdated TripConfirmed
        TripCancelled CancellationRequested
        TripClosed NoteAdded
    }
    TripFormRequest <|-- StoreTripRequest
    TripFormRequest <|-- UpdateTripRequest
    TripController ..> StoreTripRequest
    TripController ..> UpdateTripRequest
    TripStateController ..> ConfirmTripRequest
    StoreTripRequest ..> TripSubmission : builds
    UpdateTripRequest ..> TripSubmission : builds
    TripController --> TripWorkflow
    TripStateController --> TripWorkflow
    TripWorkflow --> PritomnostGateway
    TripWorkflow --> ExpenseReceiptStore
    TripWorkflow ..> TripState : checks
    TripWorkflow ..> AbsenceSync : returns
    TripWorkflow ..> TripEvent : dispatches
    TripWorkflow ..> BusinessTrip : saves
```

`TripNoteController` and `TripAttachmentController` call `TripWorkflow::addNote` and `TripWorkflow::replaceAttachment` the same way. `ConfirmTripRequest`, `CancelTripRequest` and `RequestTripCancellationRequest` extend `FormRequest` directly. The `TripEvent` box stands for seven separate event classes.

### 3.2 Mail

```mermaid
classDiagram
    class TripCreated
    class TripUpdated
    class TripConfirmed {
        +trip BusinessTrip
        +absencesRecorded bool
    }
    class TripCancelled
    class CancellationRequested
    class TripClosed
    class NoteAdded
    class NotifySecretariatOfNewTrip
    class NotifySecretariatOfTripUpdate
    class NotifyTravellerOfConfirmation
    class AskToApproveAbsences
    class NotifyTravellerOfCancellation
    class NotifySecretariatOfCancellationRequest
    class NotifyTravellerOfClosing
    class NotifySecretariatOfNote
    class SendsTripMail {
        <<trait>>
        -mailSecretariat()
        -mailTraveller()
    }
    class DeliverMail {
        <<Queued Job>>
        +tries int
        +backoff() list
        +handle()
        +failed(Throwable)
    }
    class SimpleMail {
        +recipient string
        +subjectLine string
    }
    class EventServiceProvider {
        <<wiring>>
        #listen array
    }
    TripCreated --> NotifySecretariatOfNewTrip
    TripUpdated --> NotifySecretariatOfTripUpdate
    TripConfirmed --> NotifyTravellerOfConfirmation
    TripConfirmed --> AskToApproveAbsences
    TripCancelled --> NotifyTravellerOfCancellation
    CancellationRequested --> NotifySecretariatOfCancellationRequest
    TripClosed --> NotifyTravellerOfClosing
    NoteAdded --> NotifySecretariatOfNote
    NotifySecretariatOfNewTrip ..> SendsTripMail : uses
    NotifyTravellerOfConfirmation ..> SendsTripMail : uses
    SendsTripMail ..> DeliverMail : dispatches one per recipient
    AskToApproveAbsences ..> DeliverMail : dispatches one per approver
    DeliverMail o-- SimpleMail
    EventServiceProvider ..> TripCreated : maps
```

The seven listeners other than `AskToApproveAbsences` use the trait `SendsTripMail` (only two are drawn). All seven events implement `ShouldDispatchAfterCommit`. `EventServiceProvider::$listen` holds the whole event to listener map (it turns off auto discovery).

### 3.3 Documents

```mermaid
classDiagram
    class DocumentType {
        <<enumeration>>
        FOREIGN_TRIP_AFFIDAVIT
        COMPENSATION_AGREEMENT
        CONTROL_SHEET
        PAYMENT_ORDER
        DOMESTIC_REPORT
        FOREIGN_REPORT
        TRIP_FORM
        +documentFor(BusinessTrip, DocumentSettings) TripDocument
        +fileName() string
    }
    class TripDocument {
        <<Strategy interface>>
        +refusal() string
        +extension() string
        +download(string) BinaryFileResponse
    }
    class LatexDocument {
        <<Template Method>>
        #type() DocumentType
        #values() array
    }
    class FilledFeeDocument {
        <<Template Method>>
        #template() FillableTemplate
        #values() array
    }
    class TripReport {
        <<abstract>>
        #tripType() TripType
    }
    class FillableTemplate {
        <<interface>>
        +filledWith(array) string
    }
    class DocumentSettings {
        +current() DocumentSettings
        +forTemplates() array
    }
    TripDocument <|.. LatexDocument
    TripDocument <|.. FilledFeeDocument
    LatexDocument <|-- ForeignTripAffidavit
    LatexDocument <|-- CompensationAgreement
    LatexDocument <|-- TripForm
    LatexDocument <|-- TripReport
    TripReport <|-- DomesticReport
    TripReport <|-- ForeignReport
    FilledFeeDocument <|-- ControlSheet
    FilledFeeDocument <|-- PaymentOrder
    FillableTemplate <|.. WordTemplate
    FillableTemplate <|.. SpreadsheetTemplate
    FilledFeeDocument ..> FillableTemplate : fills
    DocumentType ..> TripDocument : creates
    DocumentType ..> DocumentSettings : passes on
```

`DocumentType::documentFor` is the only place where a kind becomes a class. `ControlSheet` uses `WordTemplate` and `PaymentOrder` uses `SpreadsheetTemplate`. Their marks come from `ControlSheetContent` and `PaymentOrderContent`, which share `PrepaidFeeDocument`. `TripForm` gets its values from `TripFormContent`.

### 3.4 Form requests, view models, deadlines

```mermaid
classDiagram
    class TripFormRequest {
        <<Form Request>>
        #travellerRules() array
        #itineraryRules() array
        #tripDetailRules() array
        #expenseRules(BusinessTrip) array
        #expensesOf(BusinessTrip) array
    }
    class StoreTripRequest {
        +rules() array
        +submission() TripSubmission
    }
    class UpdateTripRequest {
        +rules() array
        +sentBySecretariat() bool
        +filesReport() bool
    }
    class TripSubmission {
        <<Parameter Object>>
    }
    class BusinessTripController {
        +create(Request)
        +edit(BusinessTrip)
    }
    class TripFormOptions {
        <<View Model>>
        +forNewTrip(User) TripFormOptions
        +forTripSeenBy(BusinessTrip, User) TripFormOptions
    }
    class ReceiptList {
        <<View Model>>
        +of(BusinessTrip, ReceiptKind) array
    }
    class ExpenseReceiptController
    class BusinessTrip {
        +offeredExpenses() array
        +reportDueOn() CarbonInterface
    }
    class Deadlines {
        +reportDueDays() int
        +reportDeadlineReminderAfterDays() int
        +noticeWorkingDays(TripType) int
        +invitationValidDays() int
    }
    class TripController
    TripFormRequest <|-- StoreTripRequest
    TripFormRequest <|-- UpdateTripRequest
    StoreTripRequest ..> TripSubmission
    UpdateTripRequest ..> TripSubmission
    BusinessTripController --> TripFormOptions
    ExpenseReceiptController --> ReceiptList
    BusinessTrip ..> Deadlines : reportDueOn
    TripController ..> Deadlines : late warning
```

`BusinessTrip::offeredExpenses` lists which expenses the trip page and the trip form print offer: travelling and accommodation always, participation when no conference fee exists, insurance and advance for foreign trips, and other. The edit page and `TripFormContent` use it. `TripFormRequest` keeps its own list of expense names for validation (`expenseNames`).

## 4 Sequence diagrams

### 4.1 Create a trip

```mermaid
sequenceDiagram
    actor U as Traveller or secretariat
    participant RQ as StoreTripRequest
    participant C as TripController
    participant W as TripWorkflow
    participant DB as Database
    participant L as NotifySecretariatOfNewTrip
    participant Q as jobs table
    U->>RQ: POST trips
    RQ->>RQ: authorize with createFor, validate
    RQ-->>C: valid
    C->>W: create(traveller, submission, sender)
    W->>DB: begin transaction
    W->>DB: trip, companions, reimbursement, fee, receipts, contributions, attachment, traveller, country count
    alt everything saved
        W->>DB: commit
        W->>L: TripCreated after commit
        L->>Q: one DeliverMail per secretariat address
        W-->>C: trip
        C-->>U: redirect with message, or late warning
    else any Throwable
        W->>DB: rollback
        Note over W: files written so far are deleted by hand
        W-->>C: TripNotSaved
        C-->>U: redirect with error message
    end
```

Creating a trip does not touch Pritomnost. The absences are written when the trip is confirmed.

### 4.2 Confirm a trip

```mermaid
sequenceDiagram
    actor S as Secretariat
    participant C as TripStateController
    participant W as TripWorkflow
    participant DB as Application database
    participant G as PritomnostGateway
    participant P as Pritomnost database
    participant E as TripConfirmed listeners
    S->>C: PUT trips/id/confirm (permission process-trips)
    C->>W: confirm, or confirmLinkingAttendance
    W->>W: state.canBecome(CONFIRMED)
    Note over W: if not, TripStateNotAllowed, shown as a form error
    W->>DB: begin, set state and sofia_id, commit
    W->>G: knows(traveller)
    alt traveller is in Pritomnost
        W->>G: recordTripAbsences(trip, UNCONFIRMED)
        G->>P: begin transaction
        G->>P: one absence per day, a vacation day gives way
        alt write works
            G->>P: commit
            G-->>W: AbsenceSync written, with the taken days
        else exception
            G->>P: rollback
            Note over G: error logged with the trip id
            G-->>W: AbsenceSync failure
        end
    else not in Pritomnost
        Note over W: AbsenceSync notNeeded
    end
    W->>E: dispatch TripConfirmed(trip, absencesRecorded)
    E->>E: NotifyTravellerOfConfirmation, then AskToApproveAbsences
    Note over E: AskToApproveAbsences sends nothing unless absencesRecorded
    W-->>C: AbsenceSync
    C-->>S: redirect, message when failed, warning with the taken days
```

What is rolled back on failure: only the Pritomnost transaction, so no half of a trip's days is left there. The application database is not rolled back: the trip stays confirmed and the traveller is mailed. The secretariat sees a message that the trip was not synchronised.

A day on which the traveller already has another absence (any but a vacation) is left as it is. The trip is not written for it, and `TakenDaysWarning` names the day, not the kind of the absence. When every day is taken, nobody is asked to approve.

### 4.3 Cancel a trip

```mermaid
sequenceDiagram
    actor S as Secretariat
    participant C as TripStateController
    participant RQ as CancelTripRequest
    participant W as TripWorkflow
    participant DB as Application database
    participant G as PritomnostGateway
    participant E as TripCancelled listener
    S->>C: PUT trips/id/cancel (permission process-trips)
    C->>RQ: reasonFor(trip)
    C->>W: cancel(trip, reason)
    W->>W: state.canBecome(CANCELLED)
    W->>DB: begin, state CANCELLED and reason, country trips count minus one, commit
    alt traveller is in Pritomnost
        W->>G: removeTripAbsences(trip)
        G-->>W: AbsenceSync removed or failure
        Note over W: on failure the trip stays cancelled
    else not in Pritomnost
        Note over W: AbsenceSync notNeeded
    end
    W->>E: dispatch TripCancelled
    E->>E: NotifyTravellerOfCancellation
    W-->>C: AbsenceSync
    C-->>S: redirect, message when failed
```

A traveller who only asks for cancellation goes through `TripWorkflow::requestCancellation`: state `CANCELLATION_REQUEST` in one transaction, then `CancellationRequested`, which mails the secretariat. No absences are touched.

### 4.4 Mail delivery through the queue

```mermaid
sequenceDiagram
    participant L as Listener
    participant Q as jobs table
    participant SCH as Scheduler every minute
    participant WK as queue:work
    participant J as DeliverMail
    participant M as Mail server
    participant F as failed_jobs table
    L->>Q: DeliverMail::dispatch(SimpleMail), one job per recipient
    SCH->>WK: queue:work --stop-when-empty --max-time=50
    WK->>J: handle, attempt 1
    J->>M: Mail::to(recipient)->send
    alt sent
        M-->>J: ok
        Note over Q: job is deleted
    else mail server fails
        J-->>WK: exception
        WK->>Q: release, retry after 60 seconds
        WK->>J: handle, attempt 2
        J-->>WK: exception
        WK->>Q: release, retry after 300 seconds
        WK->>J: handle, attempt 3
        J-->>WK: exception
        WK->>J: failed(exception)
        Note over J: error logged with recipient and subject
        WK->>F: job stored
    end
```

The mail text is written when the action happens, so a retry sends the same text. `php artisan queue:retry all` puts the failed jobs back. The queue connection is set by `QUEUE_CONNECTION` (`database` in `.env.example`). Listeners run inside the request, but only the dispatch to the queue does. The sending never does. Only the mails announced by events take this way: the report reminders, the invitation and the password reset are sent directly, without the queue.

### 4.5 Print a document

```mermaid
sequenceDiagram
    actor U as User
    participant R as Route trip.export
    participant C as TripDocumentController
    participant T as DocumentType
    participant D as TripDocument
    U->>R: GET trips/id/export?fileType=n
    R->>R: login, policy view
    Note over R: no access gives 403 from the policy
    R->>C: show(trip, request)
    C->>C: requestedType
    alt missing, not a number or unknown
        C-->>U: 404
    end
    C->>T: documentFor(trip, DocumentSettings::current())
    T-->>C: TripDocument
    C->>D: refusal()
    alt refusal is not null
        C-->>U: 403 JSON with the error text
    end
    C->>D: download(fileName)
    alt document is made
        D-->>C: BinaryFileResponse
        C-->>U: file
    else any Throwable
        Note over C: logged with the trip id
        C-->>U: 500 JSON with a message
    end
```

## 5 Rules and the trip state diagram

The allowed moves live in `TripState` (a constant map read by `canBecome`). A state that is not a key of the map never changes again.

```mermaid
stateDiagram-v2
    [*] --> NEW : create
    NEW --> CONFIRMED : confirm
    NEW --> CANCELLATION_REQUEST : requestCancellation
    NEW --> CANCELLED : cancel
    CONFIRMED --> COMPLETED : fileReport or correctAndFileReport
    CONFIRMED --> CANCELLATION_REQUEST : requestCancellation
    CONFIRMED --> CANCELLED : cancel
    COMPLETED --> CLOSED : close
    CANCELLATION_REQUEST --> CANCELLED : cancel
    CLOSED --> [*]
    CANCELLED --> [*]
```

What each state allows:

| Rule | Method | NEW | CONFIRMED | COMPLETED | CANCELLATION_REQUEST | CLOSED | CANCELLED |
|---|---|---|---|---|---|---|---|
| Traveller edits the plan | `allowsTravellerEdits` | yes | no | no | no | no | no |
| Secretariat corrects | `allowsSecretariatCorrections` | yes | yes | yes | yes | yes | no |
| Traveller has returned | `hasTravellerReturned` | no | yes | yes | no | yes | no |
| Final | `isFinal` | no | no | no | no | yes | yes |

Other rules:

- The traveller edits only a `NEW` trip. For a `CONFIRMED` trip the same form files the report (`fileReport`), which sets `COMPLETED`.
- The secretariat may correct a trip in any state but `CANCELLED`. A correction of a `CLOSED` trip writes a warning to the log (who and which columns, no values).
- After any update, Pritomnost is touched only when `datetime_start`, `datetime_end` or `type` changed and the traveller is known there. Then `moveTripAbsences` runs, in one Pritomnost transaction: if the new absences cannot be written, the old ones stay. An absence that was approved stays approved.
- Every change that depends on the state runs in `transactionInSameState`: the row of the trip is locked and its stored state compared with the one the action was decided on. Of two actions at once the second waits, then is refused (`TripStateNotAllowed::changedMeanwhile`). When the state is the same, the trip is read again under the lock, so a save is compared with what is stored now, not with what the page showed.
- A trip that goes elsewhere now is counted for its new country, whoever changes it (`saveTripData`).
- A refused change throws `TripStateNotAllowed`. The exception handler turns it into an error on the form field `state`.
- A trip is late when its start is closer than `Deadlines::noticeWorkingDays` for its type. A late trip is still saved, with a warning.
- Deadlines come from `config/cesty.php` (`cesty.deadlines.*`). Read them only through `Deadlines`.
- A cancelled trip keeps the traveller's reason unless the secretariat fills in another (`CancelTripRequest::reasonFor`).
- Links in mails are built on `cesty.public_url` through `PublicAddress::of`. Empty means links stay as they are.
- The queue worker is started by the scheduler every minute (`Console/Kernel.php`), with no permanent process.

## 6 Persistence

Tables written by the refactored code. The `absence` table belongs to Pritomnost and is written only by `PritomnostGateway`.

```mermaid
erDiagram
    business_trips ||--o{ expense_receipts : has
    business_trips ||--o{ absence : "written for, by cesty_id"
    business_trips {
        bigint id
        bigint user_id
        smallint state "TripState value"
        string sofia_id
        datetime datetime_start
        datetime datetime_end
        smallint type "TripType value"
        string cancellation_reason
        string note
        bigint country_id
    }
    expense_receipts {
        bigint id
        bigint business_trip_id
        string kind "ReceiptKind value"
        string original_name
        string stored_path
        bigint size_bytes
        bigint uploaded_by
    }
    absence {
        bigint user_id
        date date_time
        time from_time
        time to_time
        string description
        int type "PritomnostAbsenceType value"
        bool confirmation
        bigint cesty_id
    }
    jobs {
        bigint id
        string queue
        longtext payload
        smallint attempts
        int available_at
    }
    failed_jobs {
        bigint id
        string uuid
        longtext payload
        longtext exception
        timestamp failed_at
    }
```

- `business_trips.state` holds the integer of `TripState`. Nothing but `TripWorkflow` may write it.
- `absence.cesty_id` is the id of the trip. It is how the gateway finds and removes the absences of one trip. Absences of other origin have no `cesty_id`.
- `absence.confirmation` is false when written at confirmation. `moveTripAbsences` keeps it true if it was already approved in Pritomnost.
- `jobs` and `failed_jobs` are the queue storage of mails. The failed table is on the application connection `cesty` (`config/queue.php`, `failed`).

## 7 Design patterns

| Pattern | Where | Problem it solves |
|---|---|---|
| Application Service | `TripWorkflow`, `ExpenseReceiptStore` | One place for state checks, transactions and events, so controllers stay thin. Files and their records are kept together. |
| Gateway | `PritomnostGateway` | The foreign database is touched in one class, with its own transaction and logging. |
| State machine in an enum | `TripState::canBecome` | The allowed moves are one table, not `if` chains in several classes. |
| Domain Event + Observer | `Events/`, `Listeners/`, `EventServiceProvider` | Mails are a reaction, not part of the saving. Adding a reaction does not change the workflow. |
| Queued Job | `DeliverMail` | A mail server failure cannot fail a request. Each recipient has own retries. |
| Parameter Object | `TripSubmission` | One typed value replaces many loose arrays between form and workflow. |
| Form Request | `TripFormRequest` and its children | Validation and the shape of the validated data live next to each other and are reused. |
| Result Object | `AbsenceSync` | The caller learns whether Pritomnost was written and which days were taken, without exceptions. |
| Strategy | `TripDocument` and its classes | Each document decides its own refusal, extension and file. |
| Factory Method | `DocumentType::documentFor` | One place turns a document kind into a class. |
| Template Method | `LatexDocument`, `FilledFeeDocument` | The printing steps are the same, only the values and the template differ. |
| View Model | `TripFormOptions`, `ReceiptList` | Templates get ready choices; no queries in views. |
| Value holder for configuration | `Deadlines`, `DocumentSettings`, `PublicAddress` | One door to configuration, so keys are not scattered as strings. |

## 8 Invariants and pitfalls

1. Every change of a trip goes through `TripWorkflow`. A controller that calls `$trip->update(['state' => ...])` skips the state check, the events and the Pritomnost sync.
2. The state check and the application transaction always come first (the state is checked again in the transaction, under a lock); the Pritomnost write and the event follow. In `confirm` and `cancel` the event comes after the Pritomnost write. In `edit`, `fileReport`, `correct` and `correctAndFileReport` (all end in `afterUpdate`) `TripUpdated` is dispatched before the Pritomnost write.
3. The two databases have no common transaction. The application database commits first. A failed Pritomnost write never undoes the trip. It shows as `AbsenceSync::failed()` and a message.
4. `TripConfirmed` carries `absencesRecorded`. `AskToApproveAbsences` relies on it, so an approver is never asked about absences that do not exist.
5. All events implement `ShouldDispatchAfterCommit`. Dispatched inside an open outer transaction, listeners wait for its commit.
6. `EventServiceProvider::$listen` is the only wiring. Auto discovery is off, so a new listener that is not listed there never runs.
7. `DeliverMail` is one job per recipient. Do not send one job to many recipients, or a retry sends the mail again to everyone.
8. The queue runs only while the scheduler runs. Without the minute scheduler entry in `Console/Kernel.php` the mails stay in `jobs`.
9. `DeliverMail::$tries` is 3 and the backoff is 60 and 300 seconds. A mail that fails the third time is kept in `failed_jobs`, not lost.
10. `TripState::TRANSITIONS` is the only definition of the allowed moves. Change it there, and update this diagram.
11. `DocumentType::documentFor` must get a new `match` arm for every new `DocumentType` case, or PHP throws an error for the unmatched case.
12. A document's `refusal()` is checked before `download()`. A refusal is a 403 answer, a failure while printing a 500 answer, both as JSON.
13. `ExpenseReceiptStore::add` deletes the files it wrote if it fails. The caller (the `create` transaction) rolls the records back, and files stored by `create` are deleted again in its `catch`.
14. `DocumentSettings::FIELDS` holds the built-in values. A key missing from the table falls back to them, so a new field needs no data migration.
