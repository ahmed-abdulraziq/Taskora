import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart' show AppLifecycleState, WidgetsBinding;
import 'package:flutter_local_notifications/flutter_local_notifications.dart';

import '../api/client.dart';
import 'session.dart';
import 'words.dart';

/// The Firebase project's public values, from
/// `--dart-define-from-file=firebase.json` (see README.md). Without them
/// the app works, with no pushes.
const _firebaseValues = (
  android: (
    key: String.fromEnvironment('FIREBASE_ANDROID_API_KEY'),
    app: String.fromEnvironment('FIREBASE_ANDROID_APP_ID'),
  ),
  ios: (
    key: String.fromEnvironment('FIREBASE_IOS_API_KEY'),
    app: String.fromEnvironment('FIREBASE_IOS_APP_ID'),
  ),
  sender: String.fromEnvironment('FIREBASE_SENDER_ID'),
  project: String.fromEnvironment('FIREBASE_PROJECT_ID'),
);

/// The phone's notifications: pushes from the server (T-705), and the
/// running timer's own (T-704).
class Push {
  Push(this._api, this._session, this._words);

  static const _timerId = 1;

  final ApiClient _api;
  final Session _session;
  final Words Function() _words;
  final _plugin = FlutterLocalNotificationsPlugin();
  final _phone = Platform.isAndroid || Platform.isIOS;
  final _ours = Platform.isIOS ? _firebaseValues.ios : _firebaseValues.android;

  /// Opens the screen a tapped notification is about.
  void Function(Json data) onOpen = (_) {};

  bool _firebase = false;
  bool _registering = false;
  int? _registeredFor;
  String? _id;
  bool? _allowed;
  Future<bool>? _asking;
  String? _timer;

  Future<void> start() async {
    if (!_phone) {
      return;
    }

    await _plugin.initialize(
      settings: const InitializationSettings(
        android: AndroidInitializationSettings('ic_notification'),
        iOS: DarwinInitializationSettings(
          requestAlertPermission: false,
          requestBadgePermission: false,
          requestSoundPermission: false,
        ),
      ),
      onDidReceiveNotificationResponse: _tapped,
    );

    final launch = await _plugin.getNotificationAppLaunchDetails();

    if (launch?.didNotificationLaunchApp ?? false) {
      _tapped(launch!.notificationResponse!);
    }

    _session
      ..addListener(_register)
      ..beforeSignOut = _forget;
    _register();
  }

  void _tapped(NotificationResponse response) {
    if (response.payload case final payload?) {
      onOpen(jsonDecode(payload) as Json);
    }
  }

  /// Tells the server where to push this phone's notifications. Quiet when
  /// it can't: everything is in the bell anyway.
  Future<void> _register() async {
    final user = _session.user?.id;

    if (user == null) {
      _registeredFor = null;

      return;
    }

    if (_ours.key == '' ||
        _registering ||
        _registeredFor == user ||
        !(_session.info?.push ?? false)) {
      return;
    }

    _registering = true;

    try {
      await _connect();

      if (await _ask()) {
        _registeredFor = user;
        // The answer comes to onRegistered, and again if it ever changes.
        await FirebaseMessaging.instance.register();

        // Known already when someone else signs in on the same phone.
        if (_id case final id?) {
          await _send(id);
        }
      }
    } on Exception catch (error) {
      _registeredFor = null;
      debugPrint('Push notifications are off: $error');
    } finally {
      _registering = false;
    }
  }

  /// [id]: the app's Firebase installation, which is where to push to.
  Future<void> _send(String id) async {
    _id = id;

    if (_session.user == null) {
      return;
    }

    try {
      await _api.put('me/push-device', {
        'token': id,
        'platform': Platform.isIOS ? 'ios' : 'android',
      });
    } on ApiError {
      _registeredFor = null;
    }
  }

  Future<void> _connect() async {
    if (_firebase) {
      return;
    }

    await Firebase.initializeApp(
      options: FirebaseOptions(
        apiKey: _ours.key,
        appId: _ours.app,
        messagingSenderId: _firebaseValues.sender,
        projectId: _firebaseValues.project,
        iosBundleId: 'app.taskora.mobile',
      ),
    );
    _firebase = true;

    final messaging = FirebaseMessaging.instance;
    await messaging.setForegroundNotificationPresentationOptions(
      alert: true,
      badge: false,
      sound: false,
    );
    messaging.onRegistered.listen(_send);
    FirebaseMessaging.onMessage.listen(_showPushed);
    FirebaseMessaging.onMessageOpenedApp.listen((m) => onOpen(m.data));
    final first = await messaging.getInitialMessage();

    if (first != null) {
      onOpen(first.data);
    }
  }

  /// The chat on screen, which needs no notifications of its messages.
  String? reading;

  /// Whether the server's pushes reach this phone.
  bool get _pushed => _registeredFor != null;

  /// Asks to notify, while someone is there to answer.
  Future<void> prepare() async {
    if (_phone) {
      await _ask();
    }
  }

  /// Shows a notification the app heard of by itself, when pushes don't
  /// bring it.
  Future<void> alert({
    required String id,
    required String title,
    required String body,
    required Json data,
  }) async {
    final chat = data['conversation_id'];
    final front =
        WidgetsBinding.instance.lifecycleState == AppLifecycleState.resumed;

    if (!_phone ||
        _pushed ||
        (front && chat != null && '$chat' == reading) ||
        !await _ask()) {
      return;
    }

    await _show(
      chat == null ? _number(id) : _chatNumber('$chat'),
      title,
      body,
      data,
    );
  }

  static int _number(String id) => id.hashCode & 0x7fffffff;

  /// One for each chat: its last message.
  static int _chatNumber(String chat) => _number('chat-$chat');

  /// Its messages are read now.
  Future<void> clearChat(String chat) async {
    if (_phone) {
      await _plugin.cancel(id: _chatNumber(chat));
    }
  }

  /// Android leaves showing a push to the app while it is open.
  Future<void> _showPushed(RemoteMessage message) async {
    final said = message.notification;

    if (!Platform.isAndroid || said == null) {
      return;
    }

    final chat = message.data['conversation_id'];

    if (chat == null || chat != reading) {
      await _show(
        chat == null ? _number('${message.messageId}') : _chatNumber('$chat'),
        said.title,
        said.body,
        message.data,
      );
    }
  }

  Future<void> _show(int id, String? title, String? body, Json data) =>
      _plugin.show(
        id: id,
        title: title,
        body: body,
        payload: jsonEncode(data),
        notificationDetails: NotificationDetails(
          android: data['type'] == 'chat.message'
              ? AndroidNotificationDetails(
                  'chat',
                  _words()('chat.title'),
                  importance: Importance.high,
                  priority: Priority.high,
                )
              : AndroidNotificationDetails(
                  'default',
                  _words()('mobile.push.channel'),
                ),
        ),
      );

  /// Asks the person once, however many wait for the answer: pushes and
  /// the timer can both want it while the question is still on screen.
  Future<bool> _ask() =>
      _asking ??= _askPerson().whenComplete(() => _asking = null);

  /// Android needs its channels before pushes come.
  Future<bool> _askPerson() async {
    final android = _plugin
        .resolvePlatformSpecificImplementation<
          AndroidFlutterLocalNotificationsPlugin
        >();

    if (android == null) {
      return await _plugin
              .resolvePlatformSpecificImplementation<
                IOSFlutterLocalNotificationsPlugin
              >()
              ?.requestPermissions(alert: true, sound: true) ??
          false;
    }

    if (_allowed == null) {
      await android.createNotificationChannel(
        AndroidNotificationChannel('default', _words()('mobile.push.channel')),
      );
      await android.createNotificationChannel(
        AndroidNotificationChannel(
          'chat',
          _words()('chat.title'),
          importance: Importance.high,
        ),
      );
    }

    return _allowed ??= await android.requestNotificationsPermission() ?? false;
  }

  Future<void> _forget() async {
    _timer = null;
    await _plugin.cancelAll();
  }

  /// Keeps a notification up while the timer runs, so it isn't forgotten
  /// with the app closed. Android only: iOS has no lasting notifications.
  Future<void> showTimer({
    required String title,
    required DateTime since,
  }) async {
    final timer = '$title$since';

    if (!Platform.isAndroid || _timer == timer) {
      return;
    }

    _timer = timer;

    // It can have been stopped while the person was making up their mind.
    if (await _ask() && _timer == timer) {
      await _plugin.show(
        id: _timerId,
        title: title,
        body: _words()('time.running'),
        payload: '{"type":"timer"}',
        notificationDetails: NotificationDetails(
          android: AndroidNotificationDetails(
            'timer',
            _words()('time.timer'),
            importance: Importance.low,
            ongoing: true,
            autoCancel: false,
            onlyAlertOnce: true,
            when: since.millisecondsSinceEpoch,
            usesChronometer: true,
          ),
        ),
      );
    }
  }

  Future<void> hideTimer() async {
    if (_timer != null || (Platform.isAndroid && _allowed == null)) {
      _timer = null;
      await _plugin.cancel(id: _timerId);
    }
  }
}

/// The screen a notification is about. Firebase sends every value as text.
String screenFor(Json data) {
  String? value(String name) => switch (data[name]) {
    null || '' => null,
    final value => '$value',
  };

  if (data['type'] == 'timer') {
    return '/time';
  }

  if (value('meeting_id') case final id?) {
    return '/meeting/$id';
  }

  if (value('conversation_id') case final id?) {
    return '/chat/$id';
  }

  return switch ((value('project_key'), value('number'))) {
    (final key?, final number?) => '/task/$key-$number',
    (final key?, null) => '/project/$key',
    _ => '/notifications',
  };
}
