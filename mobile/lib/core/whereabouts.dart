import 'dart:async';

import 'package:geolocator/geolocator.dart';

import '../api/client.dart';

/// Why the phone couldn't say where it is; its word is under
/// mobile.locate.
enum LocateProblem { off, denied, unavailable }

/// Where the phone is now, the way the server takes it. Asks the person
/// first, the first time.
Future<Json> locate() async {
  if (!await Geolocator.isLocationServiceEnabled()) {
    throw LocateProblem.off;
  }

  var allowed = await Geolocator.checkPermission();

  if (allowed == LocationPermission.denied) {
    allowed = await Geolocator.requestPermission();
  }

  if (allowed == LocationPermission.denied ||
      allowed == LocationPermission.deniedForever) {
    throw LocateProblem.denied;
  }

  try {
    final at = await Geolocator.getCurrentPosition(
      locationSettings: const LocationSettings(
        accuracy: LocationAccuracy.high,
        timeLimit: Duration(seconds: 20),
      ),
    );

    return {
      'latitude': at.latitude,
      'longitude': at.longitude,
      'accuracy': at.accuracy,
      'mocked': at.isMocked,
    };
  } on Exception {
    // No signal in time, or turned off meanwhile.
    throw LocateProblem.unavailable;
  }
}
