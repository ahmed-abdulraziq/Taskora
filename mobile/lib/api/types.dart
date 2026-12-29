import 'client.dart';

/// The shapes of /api/v1 (see /docs/api on any Taskora server): names for
/// what is in the JSON, with nothing copied out of it.

List<T> _list<T>(Object? json, T Function(Json) of) => [
  for (final item in json as List? ?? const []) of(item as Json),
];

T? _maybe<T>(Object? json, T Function(Json) of) =>
    json == null ? null : of(json as Json);

DateTime _time(Object? iso) => DateTime.parse(iso as String);

/// The list or object an answer wraps in `data`.
List<T> listOf<T>(Object? answer, T Function(Json) of) =>
    _list((answer as Json?)?['data'], of);

T? dataOf<T>(Object? answer, T Function(Json) of) =>
    _maybe((answer as Json?)?['data'], of);

extension type Person(Json json) {
  int get id => json['id'] as int;
  String get name => json['name'] as String;
  String? get avatarUrl => json['avatar_url'] as String?;
}

extension type User(Json json) implements Person {
  String get email => json['email'] as String;
  bool get hasPassword => json['has_password'] as bool;
  String get locale => json['locale'] as String;
}

extension type Company(Json json) {
  int get id => json['id'] as int;
  String get name => json['name'] as String;
  String get slug => json['slug'] as String;
  String? get logoUrl => json['logo_url'] as String?;
  String get timezone => json['timezone'] as String;
  String get role => json['role'] as String;
}

extension type AppInfo(Json json) {
  /// The providers on the server's own sign-in page; null on a server from
  /// before it could sign the app in.
  List<String>? get browserSignIn =>
      ((json['sign_in'] as Json)['browser'] as List?)?.cast<String>();
  bool get push => json['push'] as bool;
  LiveInfo? get live => _maybe(json['live'], LiveInfo.new);
  String link(String name) => (json['links'] as Json)[name] as String;
}

extension type LiveInfo(Json json) {
  String get key => json['key'] as String;
  String get host => json['host'] as String;
  int get port => json['port'] as int;
  bool get secure => json['scheme'] == 'https';
}

extension type ProjectRef(Json json) {
  int get id => json['id'] as int;
  String get key => json['key'] as String;
  String get name => json['name'] as String;
  String get color => json['color'] as String;
}

/// A status or a label: a name with a colour.
extension type Tag(Json json) {
  int get id => json['id'] as int;
  String get name => json['name'] as String;
  String get color => json['color'] as String;
}

/// What the timer and the timesheet say about a task.
extension type TaskRef(Json json) {
  int get id => json['id'] as int;
  String get ref => json['ref'] as String;
  String get title => json['title'] as String;
  ProjectRef get project => ProjectRef(json['project'] as Json);
}

extension type Task(Json json) implements TaskRef {
  int? get parentId => json['parent_id'] as int?;
  int get projectId => json['project_id'] as int;
  int get statusId => json['status_id'] as int;
  String? get description => json['description'] as String?;
  String get priority => json['priority'] as String;
  int? get estimateMinutes => json['estimate_minutes'] as int?;
  String? get dueOn => json['due_on'] as String?;
  bool get isDone => json['is_done'] as bool;
  bool get isOverdue => json['is_overdue'] as bool;
  bool get isBlocked => json['is_blocked'] as bool? ?? false;
  Tag get status => Tag(json['status'] as Json);
  List<Person> get assignees => _list(json['assignees'], Person.new);
  List<Tag> get labels => _list(json['labels'], Tag.new);
  int get subtasksCount => json['subtasks_count'] as int;
  int get subtasksDoneCount => json['subtasks_done_count'] as int;
}

/// What the signed-in person may do with something.
extension type Can(Json json) {
  bool call(String what) => json[what] as bool? ?? false;
}

extension type Project(Json json) implements ProjectRef {
  String? get description => json['description'] as String?;
  String get status => json['status'] as String;
  String? get dueOn => json['due_on'] as String?;
  int get progress => (json['progress'] as num).round();
  bool get archived => json['archived'] as bool;
  int get openTasksCount => json['open_tasks_count'] as int? ?? 0;
  List<ProjectMember> get members => _list(json['members'], ProjectMember.new);
  List<Tag> get statuses => _list(json['statuses'], Tag.new);
}

extension type ProjectMember(Json json) implements Person {
  String get role => json['role'] as String;
}

extension type FileItem(Json json) {
  int get id => json['id'] as int;
  String get name => json['name'] as String;
  int get size => json['size'] as int;
  int? get version => json['version'] as int?;
  String? get mime => json['mime_type'] as String?;
  Can get can => Can(json['can'] as Json);

  /// One the app shows itself: the server only says so of the kinds that
  /// are safe to.
  bool get isPicture =>
      json['previewable'] == true &&
      (mime?.startsWith('image/') ?? false) &&
      can('view');
}

extension type Comment(Json json) {
  int get id => json['id'] as int;
  String get body => json['body'] as String;
  bool get internal => json['internal'] as bool;
  Person? get author => _maybe(json['author'], Person.new);
  List<Person> get mentions => _list(json['mentions'], Person.new);
  List<FileItem> get files => _list(json['files'], FileItem.new);
  DateTime get createdAt => _time(json['created_at']);
  bool get edited => json['edited'] as bool;
  Can get can => Can(json['can'] as Json);
}

extension type RunningTimer(Json json) {
  int get id => json['id'] as int;
  DateTime get startedAt => _time(json['started_at']);
  DateTime get serverTime => _time(json['server_time']);
  TaskRef get task => TaskRef(json['task'] as Json);
}

extension type Timesheet(Json json) {
  String get weekStart => json['week_start'] as String;
  String get previousWeek => json['previous_week'] as String;
  String get nextWeek => json['next_week'] as String;
  List<String> get days => (json['days'] as List).cast<String>();
  String get today => json['today'] as String;
  List<TimesheetRow> get rows => _list(json['rows'], TimesheetRow.new);
  List<int> get dayTotals => (json['day_totals'] as List).cast<int>();
  int get total => json['total'] as int;
  String get status => json['status'] as String;
  String? get reviewer => (json['reviewer'] as Json?)?['name'] as String?;
  String? get reviewNote => json['review_note'] as String?;
}

extension type TimesheetRow(Json json) {
  TaskRef get task => TaskRef(json['task'] as Json);
  int get total => json['total'] as int;
}

extension type Meeting(Json json) {
  int get id => json['id'] as int;
  String get title => json['title'] as String;
  DateTime get startsAt => _time(json['starts_at']);
  DateTime get endsAt => _time(json['ends_at']);
  String get provider => json['provider'] as String;
  String? get location => json['location'] as String?;
  String? get joinUrl => json['join_url'] as String?;
  String get status => json['status'] as String;
  ProjectRef? get project => _maybe(json['project'], ProjectRef.new);
  String? get myResponse => json['my_response'] as String?;
  int get attendeeCount => json['attendee_count'] as int;
  int get acceptedCount => json['accepted_count'] as int;

  // On the meeting's own page only.
  String? get description => json['description'] as String?;
  List<Attendee> get attendees => _list(json['attendees'], Attendee.new);
  List<AgendaItem> get agenda => _list(json['agenda'], AgendaItem.new);
  String? get minutes => json['minutes'] as String?;
  String? get decisions => json['decisions'] as String?;
  List<ActionItem> get actionItems =>
      _list(json['action_items'], ActionItem.new);
}

extension type Attendee(Json json) {
  Person? get person => _maybe(json['person'], Person.new);
  String? get email => json['email'] as String?;
  String get response => json['response'] as String;
  bool get isOrganizer => json['is_organizer'] as bool;
}

extension type AgendaItem(Json json) {
  String get title => json['title'] as String;
  int? get durationMinutes => json['duration_minutes'] as int?;
}

extension type ActionItem(Json json) {
  String get title => json['title'] as String;
  Person? get assignee => _maybe(json['assignee'], Person.new);
  String? get dueOn => json['due_on'] as String?;
  String? get taskRef => (json['task'] as Json?)?['ref'] as String?;
}

extension type Chat(Json json) {
  int get id => json['id'] as int;
  String get type => json['type'] as String;
  String get name => json['name'] as String;
  bool get archived => json['archived'] as bool;
  bool get muted => json['muted'] as bool;
  List<Person> get people => _list(json['people'], Person.new);
  int get unread => json['unread'] as int? ?? 0;
  LastMessage? get lastMessage => _maybe(json['last_message'], LastMessage.new);

  // On the chat's own page only.
  List<Person> get members => _list(json['members'], Person.new);
  Can get can => Can(json['can'] as Json);
}

extension type LastMessage(Json json) {
  String? get from => json['from'] as String?;
  bool get mine => json['mine'] as bool;
  String? get text => json['text'] as String?;
  bool get hasFiles => json['has_files'] as bool;
  DateTime get at => _time(json['at']);
}

extension type Message(Json json) {
  int get id => json['id'] as int;
  int get chatId => json['conversation_id'] as int;
  Person? get user => _maybe(json['user'], Person.new);
  bool get mine => json['mine'] as bool;
  String? get body => json['body'] as String?;
  bool get deleted => json['deleted'] as bool;
  bool get edited => json['edited'] as bool;
  int get replyCount => json['reply_count'] as int;
  DateTime get createdAt => _time(json['created_at']);
  List<Reaction> get reactions => _list(json['reactions'], Reaction.new);
  List<FileItem> get files => _list(json['files'], FileItem.new);
  List<MentionedTask> get tasks => _list(json['tasks'], MentionedTask.new);
}

/// How far one of the others got in a chat.
extension type Receipt(Json json) {
  int get userId => json['user_id'] as int;
  int get deliveredId => json['delivered_id'] as int;
  int get readId => json['read_id'] as int;

  /// Null for someone who hasn't opened chat yet.
  DateTime? get joinedAt =>
      json['joined_at'] == null ? null : _time(json['joined_at']);
}

extension type Reaction(Json json) {
  String get emoji => json['emoji'] as String;
  int get count => json['count'] as int;
  bool get mine => json['mine'] as bool;
}

extension type MentionedTask(Json json) {
  String get ref => json['ref'] as String;
  String get title => json['title'] as String;
}

extension type Notice(Json json) {
  String get id => json['id'] as String;
  String get type => json['type'] as String;
  Json get data => json['data'] as Json;
  bool get read => json['read'] as bool;
  DateTime get createdAt => _time(json['created_at']);
}

extension type Member(Json json) {
  Person get user => Person(json['user'] as Json);
  String get status => json['status'] as String;
  String? get jobTitle => json['job_title'] as String?;
}

extension type Device(Json json) {
  int get id => json['id'] as int;
  String get name => json['name'] as String;
  DateTime? get lastUsedAt =>
      json['last_used_at'] == null ? null : _time(json['last_used_at']);
  bool get current => json['current'] as bool;
}

extension type AttendanceEntry(Json json) {
  String get clockedIn => json['in'] as String;
  String? get clockedOut => json['out'] as String?;
  DateTime get inAt => _time(json['in_at']);
  bool get forgotten => json['forgotten'] as bool;

  /// office or home, when it was checked.
  String? get from => json['from'] as String?;
  bool get leftElsewhere => json['left_elsewhere'] as bool? ?? false;
}

/// What clocking in needs from this person on this phone. A server from
/// before it could check sends none.
extension type ClockNeeds(Json json) {
  String get mode => json['mode'] as String? ?? 'none';
  bool get asksLocation => json['asks_location'] as bool? ?? false;
  bool get usesDevice => json['uses_device'] as bool? ?? false;

  /// approved, waiting, or null for a phone nobody registered.
  String? get device => json['device'] as String?;

  /// Approved to work from home today.
  bool get home => json['home'] as bool? ?? false;
}

extension type AttendanceDay(Json json) {
  String get day => json['day'] as String;
  String get status => json['status'] as String;
  int get seconds => json['seconds'] as int;

  /// Worked from home, or about to be.
  bool get home => entries.isEmpty
      ? status != 'absent' && (json['home'] as bool? ?? false)
      : entries.first.from == 'home';
  List<AttendanceEntry> get entries =>
      _list(json['entries'], AttendanceEntry.new);
}

extension type AttendanceMonth(Json json) {
  List<AttendanceDay> get days => _list(json['days'], AttendanceDay.new);
  int total(String what) => (json['totals'] as Json)[what] as int;
}

extension type Leave(Json json) {
  int get id => json['id'] as int;
  Person? get user => _maybe(json['user'], Person.new);
  String get type => (json['type'] as Json)['name'] as String;
  String get startsOn => json['starts_on'] as String;
  String get endsOn => json['ends_on'] as String;
  String get part => json['part'] as String;
  num get days => json['days'] as num;
  String? get reason => json['reason'] as String?;
  String get status => json['status'] as String;
  String? get reviewNote => json['review_note'] as String?;
  Can get can => Can(json['can'] as Json);
}

extension type HomeRequest(Json json) {
  int get id => json['id'] as int;
  Person? get user => _maybe(json['user'], Person.new);
  String get startsOn => json['starts_on'] as String;

  /// Null until further notice.
  String? get endsOn => json['ends_on'] as String?;

  /// ISO days, or null for every day.
  List<int>? get weekdays => (json['weekdays'] as List?)?.cast<int>();
  String? get reason => json['reason'] as String?;
  String get status => json['status'] as String;
  String? get reviewNote => json['review_note'] as String?;
  Can get can => Can(json['can'] as Json);
}

extension type LeaveBalance(Json json) {
  String get name => json['name'] as String;
  num? get total => json['total'] as num?;
  num? get left => json['left'] as num?;
}

extension type LeaveType(Json json) {
  int get id => json['id'] as int;
  String get name => json['name'] as String;
  bool get archived => json['archived'] as bool;
}

extension type Payslip(Json json) {
  int get id => json['id'] as int;
  String get month => json['month'] as String;
  String get status => json['status'] as String;
  String get currency => json['currency'] as String;
  String get gross => json['gross'] as String;
  String get deductions => json['deductions'] as String;
  String get net => json['net'] as String;
  List<PayslipLine> get lines => _list(json['lines'], PayslipLine.new);
}

extension type PayslipLine(Json json) {
  String get kind => json['kind'] as String;
  String get side => json['side'] as String;
  String? get label => json['label'] as String?;
  String get amount => json['amount'] as String;
}

/// What the ERP has for this person.
extension type MyErp(Json json) {
  bool get tracksAttendance => (json['attendance'] as Json)['enabled'] as bool;
  AttendanceEntry? get clockedIn =>
      _maybe((json['attendance'] as Json)['open'], AttendanceEntry.new);
  AttendanceDay? get today =>
      _maybe((json['attendance'] as Json)['today'], AttendanceDay.new);
  ClockNeeds get clock =>
      ClockNeeds((json['attendance'] as Json)['check'] as Json? ?? const {});
  List<LeaveBalance> get balances =>
      _list((json['leave'] as Json)['balances'], LeaveBalance.new);
  int get leaveToReview => (json['review'] as Json)['leave'] as int;
  int get homeToReview => (json['review'] as Json)['home'] as int? ?? 0;
}
