# Business trips: architecture (stage 2B, as built)

Contents: [1 Purpose](#1-purpose) | [2 Layers and dependencies](#2-layers-and-dependencies) | [3 Class diagrams](#3-class-diagrams) | [4 Sequence diagrams](#4-sequence-diagrams) | [5 Rules and the trip state diagram](#5-rules-and-the-trip-state-diagram) | [6 Persistence](#6-persistence) | [7 Design patterns](#7-design-patterns) | [8 Invariants and pitfalls](#8-invariants-and-pitfalls)

## 1 Purpose

The application plans business trips. A traveller plans a trip, the secretariat confirms it, the traveller files a report after returning, and the secretariat closes the trip or cancels it.

Stage 2A moved the rules of this process out of controllers and templates into a few small classes. Every change of a trip now goes through `TripWorkflow`. It checks the state, saves in one transaction, writes the absences to Pritomnost (the attendance system) and announces the change as an event. Listeners turn events into mails, and a queue sends them.

Stage 2B added around this core: roles with permissions instead of one admin flag, a record of every change, personal data kept in profiles, official documents kept as files, lists of choices and deadlines edited by the secretariat, and the English language.

Source: `src/app` (Services, Enums, Events, Listeners, Jobs, Documents, ViewModels, Support, Policies, Rules, Http, Models), `src/config/cesty.php`, `src/routes/web.php`.

## 2 Layers and dependencies

```mermaid
flowchart TD
    R["Routes and middleware<br/>routes/web.php, SetLocale"] --> FR["Form requests<br/>Http/Requests"]
    R --> POL["Gates and policies<br/>AuthServiceProvider, Policies"]
    FR --> C["Controllers<br/>Http/Controllers"]
    C --> VM["View models<br/>ViewModels"]
    C --> WF["TripWorkflow<br/>Services"]
    C --> DOC["Documents<br/>Documents"]
    C --> AR["DocumentArchive<br/>Services"]
    AR --> DOC
    WF --> M["Models and TripState<br/>Models, Enums"]
    WF --> GW["PritomnostGateway"]
    WF --> RS["ExpenseReceiptStore"]
    WF --> EV["Events"]
    EV --> LI["Listeners"]
    LI --> JOB["DeliverMail job"]
    JOB --> Q[("jobs table")]
    GW --> PR[("Pritomnost database")]
    M --> RC["RecordsChanges"]
    RC --> AUD[("audit_entries")]
    M --> DB[("Application database")]
    AR --> FS[("uploads disk")]
    SUP["Support: Deadlines,<br/>DocumentSettings, PublicAddress"] -.-> C
    SUP -.-> DOC
```

Who may call whom:

- Routes decide who gets in (login, the permissions and the trip policy: `view` to look, `update` to change). Form requests validate and build a `TripSubmission`. Controllers only translate between HTTP and the workflow.
- Controllers call `TripWorkflow` for every change of a trip. They never write a trip themselves and never write absences. Only the login (`UserController::authenticate`) calls `PritomnostGateway` directly to take over the account (`syncUser`). The profile, the card of a person and `PersonalDataRequest` only ask `keepsAccountOf`, and `UnusedEmail` and `UpdatePersonRequest` read the model `PritomnostUser`; none of them writes.
- `TripWorkflow` is the only class that changes the state of a trip. It is the only caller of the gateway for trip absences.
- `PritomnostGateway` is the only place that writes to the Pritomnost database (connection `dochadzka`).
- Events carry the trip and nothing else (one flag in `TripConfirmed`). Listeners may read the trip and dispatch `DeliverMail`. They never change a trip.
- Every change of a trip, its expenses, conference fee and refund, of a user, a functionary, a document setting and an SPP symbol is recorded in `audit_entries` by the trait `RecordsChanges` (model events), in the transaction of the change. Change these models only through an instance: a query update raises no events and leaves no record. Not recorded: passwords, the time of the last login, companions, contributions and receipts. `TripHistory` shows the record on the trip page to whoever processes trips.
- The personal data of a traveller change in their profile (`ProfileController`) or on their card (`PeopleController`), never with a trip. The trip form asks only for what `UserProfile::missingForTrip` names, and `UserProfile::fillIn` writes only into empty columns. `TripPreferences` prefill the form of a new trip. The name, e-mail and password of an account kept by Pritomnost (`PritomnostGateway::keepsAccountOf`) are not changed here.
- The account of somebody who assigns roles is managed only by those who assign roles (`UserPolicy::manage`).
- The official documents are made by `DocumentArchive` and kept in `issued_documents` with their file under `documents/` on the `uploads` disk; a kept one never changes. `DocumentType::offeredFor` decides which a trip has, for the page and the request alike. The trip form is never kept.
- The lists of choices (`Codebook`: means of transport, purposes, countries) are never shortened: an item is hidden (`user_visible`), because older trips refer to it. Slovakia (`Country::HOME`) can be neither renamed nor hidden, the type of a trip follows from it. `Deadlines` come from `document_settings`, otherwise from `config/cesty.php`.
- Texts are written in Slovak in the code, inside `__()`, and translated by `lang/en.json`; `TranslationsTest` fails when a text has no English. `SetLocale` takes the language from `Language::of`: the account, the switch, the browser, Slovak. A mail is written in `User::mailLanguage()` of its recipient. Documents, their file names and what is written to Pritomnost are made inside `Language::SLOVAK->during()`. Screens show `local_name` of a codebook item, documents its `name`.
- Who may do what is decided by permissions, not by roles: `Role::grants` maps a role to its `Permission` values, `AuthServiceProvider::boot` defines one gate per permission through `User::hasRoleGranting`, and routes and policies ask for the permission (`Authorize::using(Permission::...)`, `$user->can(...)`). Nothing outside `Role` compares a role name. `MainMenu` and `WorkSummary` show only what the permissions of the user allow.
- `Documents` read the trip and the settings. They never change them. Only `DocumentArchive` stores what they produce.
- `ViewModels` only read. Templates get their choices from them, not from queries.
- `Support` classes are small helpers without workflow logic. `PublicAddress` reads `config/cesty.php`; `Deadlines` and `DocumentSettings` read and store the `DocumentSetting` records (`Deadlines` falls back to `config/cesty.php`).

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
        +correct(BusinessTrip, TripSubmission) AbsenceSync
        +confirm(BusinessTrip, string) AbsenceSync
        +cancel(BusinessTrip, ?string) AbsenceSync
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
        -mail(User, BusinessTrip, string, string, Closure)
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
        +inCurrentLanguage(...) SimpleMail$
    }
    class User {
        +mailLanguage() Language
    }
    class Language {
        <<enumeration>>
        +during(callable) mixed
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
    SendsTripMail ..> User : recipient
    User ..> Language : mailLanguage
    SendsTripMail ..> Language : during
    EventServiceProvider ..> TripCreated : maps
```

The seven listeners other than `AskToApproveAbsences` use the trait `SendsTripMail` (only two are drawn). `SendsTripMail::mail` writes the text and the subject inside `$recipient->mailLanguage()->during(...)` and builds the mail with `SimpleMail::inCurrentLanguage`, which stores the locale on the mailable. So the recipient's language is fixed when the action happens, and the queue only sends. `AskToApproveAbsences` writes in Slovak: the approvers work in Pritomnost. All seven events implement `ShouldDispatchAfterCommit`. `EventServiceProvider::$listen` holds the whole event to listener map (it turns off auto discovery).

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
        +offeredFor(BusinessTrip, DocumentSettings) array$
        +isKept() bool
        +downloadNameFor(BusinessTrip, string) string
        +fileName() string
    }
    class TripDocument {
        <<Strategy interface>>
        +refusal() string
        +produce() ProducedFile
    }
    class ProducedFile {
        <<Value Object>>
        +path string
        +extension string
        +contentType string
        +pdf(string) ProducedFile$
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
        +extension() string
        +contentType() string
    }
    class DocumentArchive {
        <<Application Service>>
        +issue(BusinessTrip, DocumentType, TripDocument, User) IssuedDocument
        +exists(IssuedDocument) bool
        +absolutePath(IssuedDocument) string
    }
    class IssuedDocument {
        <<Model>>
        +document_type DocumentType
        +file_name string
        +stored_path string
    }
    class TripDocumentController {
        +issue(BusinessTrip, Request) RedirectResponse
        +download(BusinessTrip, IssuedDocument) BinaryFileResponse
        +tripForm(BusinessTrip) BinaryFileResponse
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
    TripDocument ..> ProducedFile : produces
    DocumentType ..> TripDocument : creates
    DocumentType ..> DocumentSettings : passes on
    TripDocumentController --> DocumentArchive : issue, download
    TripDocumentController ..> DocumentType : offeredFor, tripForm
    DocumentArchive ..> TripDocument : produce
    DocumentArchive ..> IssuedDocument : creates
```

`DocumentType::documentFor` is the only place where a kind becomes a class. `ControlSheet` uses `WordTemplate` and `PaymentOrder` uses `SpreadsheetTemplate`. Their marks come from `ControlSheetContent` and `PaymentOrderContent`, which share `PrepaidFeeDocument`. `TripForm` gets its values from `TripFormContent`.

`TripDocument::produce` makes a temporary file and describes it as a `ProducedFile`. A document never decides where it is kept. `DocumentArchive::issue` moves the file under `documents/<trip id>/` on the `uploads` disk and records an `IssuedDocument`. The trip form (`DocumentType::TRIP_FORM`, `isKept` is false) is the exception: `TripDocumentController::tripForm` sends the temporary file and deletes it after sending.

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
        +all() array
        +store(array) void
    }
    class CodebookController {
        +updateDeadlines(UpdateDeadlinesRequest) RedirectResponse
    }
    class TripController
    TripFormRequest <|-- StoreTripRequest
    TripFormRequest <|-- UpdateTripRequest
    StoreTripRequest ..> TripSubmission
    UpdateTripRequest ..> TripSubmission
    BusinessTripController --> TripFormOptions
    ExpenseReceiptController --> ReceiptList
    CodebookController ..> Deadlines : all, store
    BusinessTrip ..> Deadlines : reportDueOn
    TripController ..> Deadlines : late warning
```

`BusinessTrip::offeredExpenses` lists which expenses the trip page and the trip form print offer: travelling and accommodation always, participation when no conference fee exists, insurance and advance for foreign trips, and other. The edit page and `TripFormContent` use it. `TripFormRequest` keeps its own list of expense names for validation (`expenseNames`).

### 3.5 Roles, permissions and access

```mermaid
classDiagram
    class Role {
        <<enumeration>>
        SECRETARIAT
        MANAGEMENT
        ADMIN
        +grants(Permission) bool
        +label() string
    }
    class Permission {
        <<enumeration>>
        VIEW_ALL_TRIPS
        PROCESS_TRIPS
        MANAGE_PEOPLE
        MANAGE_SETTINGS
        ASSIGN_ROLES
    }
    class User {
        +hasRoleGranting(Permission) bool
        +accessRoles() Collection
        +changeRoles(Collection) void
    }
    class AuthServiceProvider {
        <<wiring>>
        +boot() void
    }
    class BusinessTripPolicy {
        <<Policy>>
        +view(User, BusinessTrip) bool
        +update(User, BusinessTrip) bool
        +createFor(User, User) bool
        +requestCancellation(User, BusinessTrip) bool
        +replaceAttachment(User, BusinessTrip) bool
        +manageReceipts(User, BusinessTrip) bool
        +manageFeeInvoice(User, BusinessTrip) bool
    }
    class UserPolicy {
        <<Policy>>
        +manage(User, User) bool
    }
    class TripPageAccess {
        <<View Model>>
        +of(BusinessTrip, User) TripPageAccess
    }
    class MainMenu {
        <<View Model>>
        +for(User) array
    }
    class WorkSummary {
        <<View Model>>
        +for(User) array
    }
    class ChangeRole {
        <<Console command>>
        +handle() int
    }
    Role ..> Permission : grants
    User ..> Role : accessRoles
    AuthServiceProvider ..> Permission : one gate each
    AuthServiceProvider ..> User : hasRoleGranting
    BusinessTripPolicy ..> Permission : can
    UserPolicy ..> Permission : can
    TripPageAccess ..> BusinessTripPolicy : can update
    MainMenu ..> Permission : can
    WorkSummary ..> Permission : can
    ChangeRole ..> User : changeRoles
```

Roles are stored by the permission package (`HasRoles` on `User`) as plain names. `User::accessRoles` turns the names back into `Role` cases and ignores unknown ones. The meaning of a role lives in `Role::grants` only: `SECRETARIAT` looks at all trips, processes them and manages people and settings; `MANAGEMENT` only looks at all trips; `ADMIN` has every permission, including `ASSIGN_ROLES`. `ChangeRole` is the command `cesty:role`: it gives a role to an account or, with `--remove`, takes it away.

### 3.6 Record of changes

```mermaid
classDiagram
    class RecordsChanges {
        <<trait, Observer>>
        +bootRecordsChanges() void$
        +save(array) bool
        +delete() bool
        -recordChange(AuditAction, string, mixed, mixed)
    }
    class AuditEntry {
        <<Model>>
        +auditable() MorphTo
        +user() BelongsTo
    }
    class AuditAction {
        <<enumeration>>
        CREATED
        CHANGED
        DELETED
    }
    class TripHistory {
        <<View Model>>
        +of(BusinessTrip) array$
    }
    class BusinessTrip
    class User
    class Expense
    class Reimbursement
    class ConferenceFee
    class Staff
    class DocumentSetting
    class SppSymbol
    class BusinessTripController {
        +edit(BusinessTrip)
    }
    BusinessTrip ..|> RecordsChanges
    User ..|> RecordsChanges
    Expense ..|> RecordsChanges
    Reimbursement ..|> RecordsChanges
    ConferenceFee ..|> RecordsChanges
    Staff ..|> RecordsChanges
    DocumentSetting ..|> RecordsChanges
    SppSymbol ..|> RecordsChanges
    RecordsChanges ..> AuditEntry : creates
    AuditEntry ..> AuditAction : action
    User ..> AuditEntry : changeRoles records
    TripHistory ..> AuditEntry : reads
    BusinessTripController --> TripHistory : only for process-trips
```

`ExpenseReceipt`, companions and contributions do not use the trait. The trait is drawn as implemented only to keep the picture short: the models `use` it.

### 3.7 People, profile and trip preferences

```mermaid
classDiagram
    class ProfileController {
        +edit(Request, PritomnostGateway) View
        +update(UpdateProfileRequest) RedirectResponse
        +changeLogin(ChangeLoginRequest) RedirectResponse
    }
    class PeopleController {
        +index(Request) View
        +edit(User, PritomnostGateway) View
        +update(UpdatePersonRequest, User) RedirectResponse
        +activate(User) RedirectResponse
        +deactivate(Request, User) RedirectResponse
        +changeRoles(ChangeRolesRequest, User) RedirectResponse
    }
    class PersonalDataRequest {
        <<abstract Form Request>>
        +person() User
        +personalData() array
    }
    class UpdateProfileRequest {
        +language() Language
        +tripPreferences() array
    }
    class UpdatePersonRequest {
        +card() array
    }
    class ChangeLoginRequest {
        +newPassword() string
    }
    class ChangeRolesRequest {
        +roles() Collection
    }
    class UnusedEmail {
        <<Validation Rule>>
        +validate(string, mixed, Closure) void
    }
    class UserProfile {
        <<Service>>
        +missingForTrip(User) array$
        +fillIn(User, array) void$
    }
    class TripPreferences {
        <<Model>>
        +USUAL_TIME_START
        +USUAL_TIME_END
    }
    class UserPolicy {
        +manage(User, User) bool
    }
    class PritomnostGateway {
        +keepsAccountOf(User) bool
    }
    class TripWorkflow
    class TripFormRequest
    class BusinessTripController
    PersonalDataRequest <|-- UpdateProfileRequest
    PersonalDataRequest <|-- UpdatePersonRequest
    ProfileController ..> UpdateProfileRequest
    ProfileController ..> ChangeLoginRequest
    PeopleController ..> UpdatePersonRequest
    PeopleController ..> ChangeRolesRequest
    UpdatePersonRequest ..> UnusedEmail
    ChangeLoginRequest ..> UnusedEmail
    PersonalDataRequest ..> PritomnostGateway : keepsAccountOf
    ProfileController ..> TripPreferences : updateOrCreate
    BusinessTripController ..> TripPreferences : prefill
    TripFormRequest ..> UserProfile : missingForTrip
    TripWorkflow ..> UserProfile : fillIn
    PeopleController ..> UserPolicy : route can manage
```

`User::tripPreferences` is a one to one relation. `UnusedEmail` also asks the Pritomnost users, because an e-mail there belongs to another person. Both the profile and the card are the only places where the personal data of an existing account are edited.

### 3.8 Lists of choices and deadlines

```mermaid
classDiagram
    class Codebook {
        <<enumeration>>
        TRANSPORTS
        PURPOSES
        COUNTRIES
        +model() string
        +items() Builder
        +label() string
        +nameMaxLength() int
    }
    class CodebookItem {
        <<trait>>
        +localName Attribute
        +scopeOffered(Builder)
        +isFixed() bool
    }
    class Transport
    class TripPurpose
    class Country {
        +HOME string
        +isFixed() bool
    }
    class CodebookController {
        +index() View
        +store(SaveCodebookItemRequest, Codebook) RedirectResponse
        +update(SaveCodebookItemRequest, Codebook) RedirectResponse
        +updateDeadlines(UpdateDeadlinesRequest) RedirectResponse
    }
    class SaveCodebookItemRequest {
        +filledItem() Model
    }
    class UpdateDeadlinesRequest
    class Deadlines {
        <<Support>>
        +all() array
        +store(array) void
    }
    class TripFormOptions {
        <<View Model>>
        +forNewTrip(User) TripFormOptions
    }
    Codebook ..> Transport : model
    Codebook ..> TripPurpose : model
    Codebook ..> Country : model
    Transport ..|> CodebookItem
    TripPurpose ..|> CodebookItem
    Country ..|> CodebookItem
    CodebookController ..> Codebook
    CodebookController ..> SaveCodebookItemRequest
    CodebookController ..> UpdateDeadlinesRequest
    CodebookController ..> Deadlines
    SaveCodebookItemRequest ..> CodebookItem : isFixed
    TripFormOptions ..> CodebookItem : offered, localName
```

The page `codebooks.index` shows one section per `Codebook` case and one for the deadlines. The secretariat adds items, renames them, adds the English name (`name_en`) and hides them (`user_visible`). `Deadlines::store` writes `document_settings` rows, so a deadline changes without a deploy.

### 3.9 Language

```mermaid
classDiagram
    class Language {
        <<enumeration>>
        SLOVAK
        ENGLISH
        +COOKIE string
        +of(Request) Language$
        +switchedTo(Request) Language$
        +during(callable) mixed
        +ownName() string
    }
    class SetLocale {
        <<Middleware>>
        +handle(Request, Closure) Response
    }
    class LanguageController {
        +__invoke(Request, Language) RedirectResponse
    }
    class User {
        +language Language
        +mailLanguage() Language
    }
    class ProfileController
    class SimpleMail {
        +inCurrentLanguage(...) SimpleMail$
    }
    SetLocale ..> Language : of
    LanguageController ..> Language : cookie
    LanguageController ..> User : saves the choice
    ProfileController ..> User : language
    User ..> Language : mailLanguage
    SimpleMail ..> Language : current locale
```

`SetLocale` is in the `web` middleware group right after the session, before everything that may answer with a text. `LanguageController` is a single action: it saves the language on the account of a logged in user, sets the cookie `language` for a year and returns to the previous page, or to the home page when that page no longer exists, so the switch never ends on an error page.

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

### 4.5 Issue, download and print a document

```mermaid
sequenceDiagram
    actor U as User
    participant C as TripDocumentController
    participant T as DocumentType
    participant A as DocumentArchive
    participant D as TripDocument
    participant FS as uploads disk
    participant DB as Application database
    U->>C: POST trips/id/documents with fileType (policy update)
    C->>C: requestedType
    alt not a number, unknown or not kept
        C-->>U: 404
    end
    C->>T: offeredFor(trip, settings)
    alt the type is not offered
        C-->>U: 403
    end
    C->>T: documentFor(trip, settings)
    C->>A: issue(trip, type, document, user)
    A->>D: produce, inside Language.SLOVAK.during
    D-->>A: ProducedFile, a temporary file
    A->>FS: store under documents/trip id/ with a random name
    A->>DB: create IssuedDocument
    alt storing or saving fails
        A->>FS: delete the stored file
        A-->>C: exception
        Note over C: logged with the trip id
        C-->>U: redirect to the documents of the trip, with a warning
    else done
        Note over A: the temporary file is always deleted
        A-->>C: IssuedDocument
        C-->>U: redirect to the documents, flash issued_document
    end
    U->>C: GET trips/id/documents/issuedDocument (policy view)
    C->>A: exists, absolutePath
    A-->>C: the stored file
    C-->>U: the file as it was issued, or 404 when the file is gone
```

`DocumentType::offeredFor` returns nothing for a trip in state `NEW`, and otherwise every kept type whose `refusal()` is null. The page and the request ask the same method, so a type that is not offered cannot be issued by a hand made request. A kept document never changes: a new issue creates a new `IssuedDocument`, and the old ones stay.

The trip form is not kept. `GET trips/id/form` (policy `view`) calls `TripDocumentController::tripForm`, which makes the file from the current data inside `Language::SLOVAK->during`, sends it as a download and deletes it after sending. When printing fails, the user is redirected to the documents of the trip with a warning, and the exception is logged with the trip id.

### 4.6 Record a change

```mermaid
sequenceDiagram
    participant X as Workflow, controller or command
    participant M as Model with RecordsChanges
    participant DB as Application database
    participant H as TripHistory
    X->>M: save, update or delete (an instance)
    M->>DB: begin transaction (the trait wraps save and delete)
    M->>DB: write the row
    M->>M: model event created, updated or deleted
    M->>DB: one AuditEntry per changed column, with Auth id, old and new value
    M->>DB: commit
    Note over M: id, timestamps, last_login, password, remember_token and trips_count are never recorded
    H->>DB: AuditEntry of the trip and of its parts
    H-->>X: rows of when, who, what, from, to
```

A created model gets one entry without a column. An updated one gets one entry per changed column. A deleted one gets one entry per column that held a value. If the entry cannot be written, the change is rolled back with it. `User::changeRoles` records the change of roles as one entry for the column `roles`, in the same way.

### 4.7 Choose the language and write a mail

```mermaid
sequenceDiagram
    actor U as User
    participant SL as SetLocale
    participant L as Language
    participant LC as LanguageController
    participant LI as Listener
    participant R as Recipient, a User
    participant Q as DeliverMail
    U->>LC: POST language/en
    LC->>LC: save on the account when logged in
    LC-->>U: redirect to the previous page, cookie language
    U->>SL: any later request
    SL->>L: of(request)
    Note over L: account, then cookie, then browser, then Slovak
    L-->>SL: Language
    SL->>SL: App.setLocale
    LI->>R: mailLanguage()
    Note over R: the account language, Slovak when never chosen
    LI->>L: during, text and subject written in that language
    LI->>Q: dispatch SimpleMail.inCurrentLanguage
    Note over Q: the locale is stored on the mail, so the queue sends it in that language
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
- Deadlines are stored in `document_settings` (keys such as `Deadlines::REPORT_DUE`) and edited on the page of lists. A key that is not stored falls back to `config/cesty.php` (`cesty.deadlines.*`). Read them only through `Deadlines`. `Deadlines::store` flushes the cached values.
- A cancelled trip keeps the traveller's reason unless the secretariat fills in another (`CancelTripRequest::reasonFor`).
- Links in mails are built on `cesty.public_url` through `PublicAddress::of`. Empty means links stay as they are.
- The queue worker is started by the scheduler every minute (`Console/Kernel.php`), with no permanent process.

### Roles and permissions

| Permission | `SECRETARIAT` | `MANAGEMENT` | `ADMIN` | What it opens |
|---|---|---|---|---|
| `VIEW_ALL_TRIPS` | yes | yes | yes | all trips, not only one's own |
| `PROCESS_TRIPS` | yes | no | yes | confirm, cancel, close, correct, the history of a trip |
| `MANAGE_PEOPLE` | yes | no | yes | the list of people and their cards |
| `MANAGE_SETTINGS` | yes | no | yes | lists, deadlines, document settings, SPP symbols |
| `ASSIGN_ROLES` | no | no | yes | `PeopleController::changeRoles` |

An account may hold several roles; it has a permission when any of them grants it. A traveller without a role sees and changes only their own trips (`BusinessTripPolicy::view`, `update`). `UserPolicy::manage` lets a person with `MANAGE_PEOPLE` open the card of another account, except the card of somebody who holds `ASSIGN_ROLES` unless the viewer holds it too.

### Lists of choices

- An item is never deleted. `user_visible` false hides it from `CodebookItem::scopeOffered`, so new trips cannot choose it, while a trip that already has it keeps it (`TripFormOptions` adds the chosen one).
- A fixed item (`Country::HOME`) cannot be saved through `SaveCodebookItemRequest`: its `authorize` refuses.
- A screen shows `local_name`: `name_en` when the language is English and the English name is filled in, otherwise `name`. Documents and Pritomnost use `name`.

### Personal data of a traveller

- `UserProfile::missingForTrip` lists the columns the trip form must still ask for (department, and the address for types that give one).
- `UserProfile::fillIn` writes only into columns that are empty and only non empty values, so a trip form never overwrites what the profile holds.

## 6 Persistence

Tables written by the refactored code and by stage 2B. The `absence` table belongs to Pritomnost and is written only by `PritomnostGateway`.

```mermaid
erDiagram
    business_trips ||--o{ expense_receipts : has
    business_trips ||--o{ absence : "written for, by cesty_id"
    business_trips ||--o{ issued_documents : has
    users ||--o{ business_trips : travels
    users ||--o| trip_preferences : has
    users ||--o{ issued_documents : issued_by
    users ||--o{ audit_entries : "made by"
    transports ||--o{ trip_preferences : usual
    users {
        bigint id
        string language "sk or en, null until chosen"
        string email
        smallint user_type "UserType value"
        smallint status "UserStatus value"
    }
    audit_entries {
        bigint id
        string auditable_type
        bigint auditable_id
        bigint user_id "null for the system"
        string action "AuditAction value"
        string column_name
        text old_value
        text new_value
        timestamp created_at
    }
    issued_documents {
        bigint id
        bigint business_trip_id
        smallint document_type "DocumentType value"
        string file_name
        string content_type
        string stored_path "under documents/ on the uploads disk"
        bigint issued_by
        timestamp created_at
    }
    trip_preferences {
        bigint id
        bigint user_id "unique"
        string place_start
        string place_end
        string time_start
        string time_end
        bigint transport_id
        bigint spp_symbol_id
    }
    trip_purposes {
        bigint id
        string name
        string name_en
        bool user_visible
    }
    countries {
        bigint id
        string name
        string name_en
        bool user_visible
    }
    transports {
        bigint id
        string name
        string name_en
        bool user_visible
    }
    document_settings {
        string key "also the deadline keys"
        string value
    }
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
- `audit_entries.auditable_type` and `auditable_id` point to any model that uses `RecordsChanges` (a morph relation, so no foreign key). `user_id` is null when nobody was logged in. A row is written once and never changed.
- `issued_documents` rows and their files are never changed or deleted by the application. `stored_path` is a random name, never the name the user sees (`file_name`).
- `users.language` is null until the person chooses. Mails then go in Slovak (`User::mailLanguage`).
- `name_en` is optional on all three lists. `user_visible` only hides an item from new choices. `transports` has the same columns as the other two lists.
- Roles live in the tables of the permission package, not in a column of `users`. `UserType` no longer holds an admin value.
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
| Strategy | `TripDocument` and its classes | Each document decides its own refusal and how its file is produced. |
| Factory Method | `DocumentType::documentFor` | One place turns a document kind into a class. |
| Template Method | `LatexDocument`, `FilledFeeDocument` | The printing steps are the same, only the values and the template differ. |
| View Model | `TripFormOptions`, `ReceiptList`, `TripPageAccess`, `MainMenu`, `WorkSummary`, `TripHistory` | Templates get ready choices and ready rows; no queries or permission logic in views. |
| Policy and Gate | `BusinessTripPolicy`, `UserPolicy`, gates of `AuthServiceProvider` | Access rules are asked in one place, as permissions, never as role names. |
| Observer (model events, as a trait) | `RecordsChanges` | Every change is recorded in the transaction of the change, without a call in each controller. |
| Value Object | `ProducedFile` | A document hands over its file, type and extension as one value. |
| Application Service | `DocumentArchive` | Storing the file and its record are kept together; a failure removes the file. |
| Enum with behaviour | `Role::grants`, `Codebook::model`, `Language::during` | The meaning of a case sits next to the case, not in `if` chains. |
| Trait (shared behaviour) | `CodebookItem`, `SendsTripMail` | Three lists and several listeners share their code without a base class. |
| Validation Rule | `UnusedEmail` | The rule that an e-mail is free, in both databases, is written once for two forms. |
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
12. A document's `refusal()` is checked by `DocumentType::offeredFor`, before `DocumentArchive::issue`. A type that is not offered is a 403 answer; a failure while printing is logged and shown as a warning on the page of the trip.
13. `ExpenseReceiptStore::add` deletes the files it wrote if it fails. The caller (the `create` transaction) rolls the records back, and files stored by `create` are deleted again in its `catch`.
14. `DocumentSettings::FIELDS` holds the built-in values. A key missing from the table falls back to them, so a new field needs no data migration.
15. A permission is checked, never a role name. A new permission needs a case in `Permission`, a line in `Role::permissions` and nothing else: `AuthServiceProvider::boot` defines the gate for every case.
16. Change a model with `RecordsChanges` only through an instance (`$model->update`, `->save`, `->delete`). A query update (`Model::where(...)->update`) raises no model events and leaves no record.
17. `audit_entries` rows are written by `RecordsChanges` only. Do not write them by hand, and never record passwords or tokens (`$neverRecorded`).
18. A kept document (`IssuedDocument`) is never overwritten or deleted. The trip form is the only document made again on every download.
19. Every `__()` text is Slovak in the code and has an English line in `lang/en.json`. A document, its file name, a receipt folder name, the text sent to Pritomnost and the mail to approvers are made inside `Language::SLOVAK->during()`, so they do not follow the language of the viewer.
20. A mail is written in the language of its recipient at the moment of the action, and `SimpleMail::inCurrentLanguage` stores that locale on the mailable. A mail built with `new SimpleMail` outside `during` is written in the language of whoever triggered it.
21. A list item is hidden, never deleted: trips refer to it. `Country::HOME` is fixed. A new list item class needs `use CodebookItem` and the columns `name_en` and `user_visible`.
22. `UserProfile::fillIn` never overwrites a filled column. The place to change personal data is the profile or the card, not the trip form.
23. The account of somebody with `ASSIGN_ROLES` can be managed only by someone with `ASSIGN_ROLES` (`UserPolicy::manage`); the route `people.roles` needs the permission itself.
