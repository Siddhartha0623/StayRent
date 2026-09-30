import 'dart:async';
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:go_router/go_router.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:image_picker_platform_interface/image_picker_platform_interface.dart';

import 'package:stayrent_owner/config/theme.dart';
import 'package:stayrent_owner/models/property.dart';
import 'package:stayrent_owner/providers/property_provider.dart';
import 'package:stayrent_owner/screens/property/add_property_screen.dart';
import 'package:stayrent_owner/screens/property/edit_property_screen.dart';
import 'package:stayrent_owner/widgets/custom_button.dart';

/// Records create attempts so the tests can assert the exact payload and that
/// a double tap only ever produces one request.
class _FakePropertyNotifier extends PropertyNotifier {
  _FakePropertyNotifier({this.result, this.gate});

  final PropertyCreateResult? result;
  final Completer<void>? gate;
  final List<Map<String, dynamic>> createPayloads = [];
  final List<List<File>> createFiles = [];
  final List<List<String>> createCategories = [];
  final List<String> updateCalls = [];
  int createCalls = 0;

  @override
  Future<void> fetchMyProperties({bool refresh = false}) async {}

  @override
  Future<PropertyCreateResult> createPropertyWithImages(
    Map<String, dynamic> data,
    List<File> files, {
    required List<String> categories,
  }) async {
    createCalls++;
    createPayloads.add(data);
    createFiles.add(files);
    createCategories.add(categories);
    await gate?.future;
    return result ?? const PropertyCreateResult(id: 1);
  }

  @override
  Future<bool> updateProperty(String id, Map<String, dynamic> data) async {
    updateCalls.add(id);
    return true;
  }

  @override
  Future<Property?> getPropertyById(String id) async => Property(
        id: 7,
        ownerId: 1,
        title: 'Existing 2BHK',
        description: 'Loaded for the edit regression test',
        propertyType: 'Apartment',
        roomType: '2 BHK',
        address: '22 Test Road',
        city: 'Bengaluru',
        state: 'Karnataka',
        rentAmount: 12000,
        depositAmount: 24000,
        totalRooms: 2,
        createdAt: '2026-01-01',
        updatedAt: '2026-01-01',
      );
}

/// Serves a fixed list of photo paths to the image picker.
class _FakeImagePickerPlatform extends ImagePickerPlatform {
  _FakeImagePickerPlatform(this.paths);

  final List<String> paths;

  @override
  Future<List<XFile>?> getMultiImage({
    double? maxWidth,
    double? maxHeight,
    int? imageQuality,
  }) async =>
      [for (final path in paths) XFile(path)];
}

/// 1x1 PNG so `Image.file` decodes without throwing in widget tests.
const List<int> _pngBytes = [
  0x89, 0x50, 0x4E, 0x47, 0x0D, 0x0A, 0x1A, 0x0A, 0x00, 0x00, 0x00, 0x0D, 0x49, 0x48, 0x44, 0x52,
  0x00, 0x00, 0x00, 0x01, 0x00, 0x00, 0x00, 0x01, 0x08, 0x06, 0x00, 0x00, 0x00, 0x1F, 0x15, 0xC4,
  0x89, 0x00, 0x00, 0x00, 0x0A, 0x49, 0x44, 0x41, 0x54, 0x78, 0x9C, 0x63, 0x00, 0x01, 0x00, 0x00,
  0x05, 0x00, 0x01, 0x0D, 0x0A, 0x2D, 0xB4, 0x00, 0x00, 0x00, 0x00, 0x49, 0x45, 0x4E, 0x44, 0xAE,
  0x42, 0x60, 0x82,
];

/// The backend only accepts 300 KB - 1 MB, so the fixture is padded to a
/// realistic size (trailing bytes after IEND are ignored by the decoder).
List<int> _pngOfSize(int bytes) => bytes <= _pngBytes.length
    ? _pngBytes
    : [..._pngBytes, ...List<int>.filled(bytes - _pngBytes.length, 0)];


late Directory _photoDir;
late ImagePickerPlatform _defaultPicker;

Future<void> _pumpFrames(WidgetTester tester, {int frames = 5}) async {
  for (var i = 0; i < frames; i++) {
    await tester.pump(const Duration(milliseconds: 100));
  }
}

/// PageView keeps the previous page in the tree, so buttons are scoped to the
/// `SingleChildScrollView` of the step identified by its header.
Future<void> _tapButton(WidgetTester tester, String label, String stepHeader) async {
  var finder = find.widgetWithText(CustomButton, label);
  if (stepHeader.isNotEmpty) {
    final page = find.ancestor(
        of: find.text(stepHeader), matching: find.byType(SingleChildScrollView));
    expect(page, findsOneWidget, reason: 'expected the "$stepHeader" step');
    finder = find.descendant(
        of: page, matching: find.widgetWithText(CustomButton, label));
  }
  expect(finder, findsOneWidget, reason: 'expected a "$label" button');
  await tester.ensureVisible(finder);
  await tester.pump();
  await tester.tap(finder);
  // Advance past the snackbar duration so it cannot cover the next button.
  await _pumpFrames(tester, frames: 2);
  await tester.pump(const Duration(seconds: 5));
}

/// A taller surface keeps the step footers inside the viewport, which also
/// exercises the real-device layout instead of a cramped 600px test window.
void _useTallSurface(WidgetTester tester) {
  tester.view.physicalSize = const Size(1000, 1600);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.reset);
}

Future<void> _pumpAddProperty(
  WidgetTester tester,
  _FakePropertyNotifier notifier,
) async {
  _useTallSurface(tester);
  final router = GoRouter(
    initialLocation: '/add-property',
    routes: [
      GoRoute(
          path: '/add-property',
          builder: (_, __) => const AddPropertyScreen()),
      GoRoute(
          path: '/properties',
          builder: (_, __) => const Scaffold(body: Text('My Properties'))),
    ],
  );
  await tester.pumpWidget(ProviderScope(
    overrides: [propertyProvider.overrideWith((ref) => notifier)],
    child: MaterialApp.router(theme: AppTheme.lightTheme, routerConfig: router),
  ));
  await _pumpFrames(tester);
}

Finder _textField(String label) => find.widgetWithText(TextFormField, label);

Finder _dropdown(String label) => find.ancestor(
      of: find.text(label),
      matching:
          find.byWidgetPredicate((w) => w is DropdownButtonFormField<String>),
    );

/// Drives the dropdown through its `onChanged` callback: opening the menu is
/// framework behaviour, while the label -> backend id mapping is app logic.
Future<void> _selectDropdown(
    WidgetTester tester, String label, String option) async {
  final field = _dropdown(label);
  expect(field, findsOneWidget, reason: 'expected the "$label" dropdown');
  await tester.ensureVisible(field);
  await tester.pump();
  final dropdown = tester.widget<DropdownButtonFormField<String>>(field);
  expect(dropdown.validator!(option), isNull,
      reason: 'expected "$option" to be a valid $label');
  dropdown.onChanged!(option);
  await _pumpFrames(tester, frames: 2);
}

/// Fills steps 0 and 1 so the details step is on screen.
Future<void> _fillStepsUpToDetails(WidgetTester tester) async {
  await tester.enterText(
      _textField('Property Title *'), 'Sunny 2BHK Flat');
  await _tapButton(tester, 'Next', 'Basic Information');
  expect(find.text('Location'), findsOneWidget);
  await tester.enterText(_textField('Address *'), '22 MG Road');
  await tester.enterText(_textField('City *'), 'Bengaluru');
  await tester.enterText(_textField('State *'), 'Karnataka');
  await _tapButton(tester, 'Next', 'Location');
  expect(find.text('Property Details'), findsOneWidget);
}

/// Walks the whole wizard, optionally adds photos and optionally submits.
Future<void> _walkWizard(
  WidgetTester tester,
  _FakePropertyNotifier notifier, {
  int photoCount = 4,
  bool addPhotos = true,
  bool submit = true,
}) async {
  await tester.enterText(
      _textField('Property Title *'), 'Sunny 2BHK Flat');
  await _tapButton(tester, 'Next', 'Basic Information');
  expect(find.text('Location'), findsOneWidget);

  await tester.enterText(_textField('Address *'), '22 MG Road');
  await tester.enterText(_textField('City *'), 'Bengaluru');
  await tester.enterText(_textField('State *'), 'Karnataka');
  await _tapButton(tester, 'Next', 'Location');
  expect(find.text('Property Details'), findsOneWidget);

  await tester.enterText(_textField('Monthly Rent (₹) *'), '15000');
  await tester.enterText(_textField('Security Deposit (₹)'), '30000');
  await tester.enterText(_textField('Rooms'), '2');
  await tester.enterText(_textField('Bathrooms'), '1');
  await _tapButton(tester, 'Next', 'Property Details');
  expect(find.text('Amenities'), findsOneWidget);

  await _selectAmenity(tester, 'WiFi');
  await _selectAmenity(tester, 'Parking');
  await _tapButton(tester, 'Next', 'Amenities');
  expect(find.text('Property Images'), findsOneWidget);

  if (addPhotos) {
    await _addPhotos(tester, photoCount);
  }

  if (submit) {
    await _tapButton(tester, 'Submit Property', 'Property Images');
  }
}

/// Amenity chips live in a `Wrap`, so they are scrolled into view first.
Future<void> _selectAmenity(WidgetTester tester, String label) async {
  final chip = find.widgetWithText(FilterChip, label);
  expect(chip, findsOneWidget, reason: 'expected the "$label" chip');
  await tester.ensureVisible(chip);
  await tester.pump();
  await tester.tap(chip);
  await _pumpFrames(tester, frames: 2);
  expect(tester.widget<FilterChip>(chip).selected, isTrue,
      reason: 'expected "$label" to be selected');
}

Future<void> _addPhotos(WidgetTester tester, int count,
    {List<int>? sizes, String extension = 'png'}) {
  final paths = <String>[];
  for (var i = 0; i < count; i++) {
    final path = '${_photoDir.path}/photo$i.$extension';
    File(path).writeAsBytesSync(
        sizes == null ? _pngOfSize(400 * 1024) : _pngOfSize(sizes[i]));
    paths.add(path);
  }
  ImagePickerPlatform.instance = _FakeImagePickerPlatform(paths);
  return _tapAdd(tester);
}

Future<void> _tapAdd(WidgetTester tester) async {
  final add = find.text('Add');
  await tester.ensureVisible(add);
  await tester.pump();
  await tester.tap(add);
  await _pumpFrames(tester, frames: 4);
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  GoogleFonts.config.allowRuntimeFetching = false;

  setUpAll(() {
    _photoDir = Directory.systemTemp.createTempSync('stayrent_i3_photos');
    _defaultPicker = ImagePickerPlatform.instance;
  });

  tearDownAll(() {
    if (_photoDir.existsSync()) _photoDir.deleteSync(recursive: true);
  });

  tearDown(() {
    ImagePickerPlatform.instance = _defaultPicker;
  });

  group('I3 Add Property validation', () {
    testWidgets(
        '1. empty form: Next is blocked with an inline message and no request',
        (tester) async {
      final notifier = _FakePropertyNotifier();
      await _pumpAddProperty(tester, notifier);

      await _tapButton(tester, 'Next', 'Basic Information');

      expect(find.text('Property title is required'), findsOneWidget);
      expect(find.text('Basic Information'), findsOneWidget);
      expect(notifier.createCalls, 0);
    });

    testWidgets(
        '2. required step fields block forward navigation before submit',
        (tester) async {
      final notifier = _FakePropertyNotifier();
      await _pumpAddProperty(tester, notifier);

      await tester.enterText(_textField('Property Title *'), 'ab');
      await _tapButton(tester, 'Next', 'Basic Information');
      expect(find.text('Property title must be at least 5 characters'),
          findsOneWidget);

      await tester.enterText(
          _textField('Property Title *'), 'Sunny 2BHK Flat');
      await _tapButton(tester, 'Next', 'Basic Information');
      expect(find.text('Location'), findsOneWidget);

      await _tapButton(tester, 'Next', 'Location');
      expect(find.text('Address is required'), findsOneWidget);
      expect(find.text('City is required'), findsOneWidget);
      expect(find.text('State is required'), findsOneWidget);
      expect(find.text('Location'), findsOneWidget);
      expect(notifier.createCalls, 0);
    });

    testWidgets(
        '3. invalid numeric values are blocked with clear messages',
        (tester) async {
      final notifier = _FakePropertyNotifier();
      await _pumpAddProperty(tester, notifier);
      await _fillStepsUpToDetails(tester);

      await tester.enterText(_textField('Monthly Rent (₹) *'), '0');
      await tester.enterText(_textField('Rooms'), '0');
      await tester.enterText(_textField('Bathrooms'), '51');
      await _tapButton(tester, 'Next', 'Property Details');

      expect(find.text('Monthly rent must be greater than 0'), findsOneWidget);
      expect(find.text('Rooms must be between 1 and 50'), findsOneWidget);
      expect(find.text('Bathrooms must be between 1 and 50'), findsOneWidget);
      expect(find.text('Property Details'), findsOneWidget);
      expect(notifier.createCalls, 0);

      // Above the maximum rent.
      await tester.enterText(_textField('Monthly Rent (₹) *'), '999999999');
      await _tapButton(tester, 'Next', 'Property Details');
      expect(find.text('Monthly rent must be at most 10000000'), findsOneWidget);
      expect(find.text('Property Details'), findsOneWidget);

      // Letters never reach the controller, so the field stays empty.
      await tester.enterText(_textField('Monthly Rent (₹) *'), '');
      await tester.enterText(_textField('Monthly Rent (₹) *'), 'abc');
      await _pumpFrames(tester, frames: 2);
      expect(
        tester.widget<TextFormField>(_textField('Monthly Rent (₹) *')).controller!.text,
        isEmpty,
      );
      await _tapButton(tester, 'Next', 'Property Details');
      expect(find.text('Monthly rent is required'), findsOneWidget);

      // Only two decimals are accepted in money fields.
      await tester.enterText(_textField('Security Deposit (₹)'), '10.999');
      await _pumpFrames(tester, frames: 2);
      expect(
        tester.widget<TextFormField>(_textField('Security Deposit (₹)')).controller!.text,
        '10.99',
      );

      // Whole-number fields reject decimals outright.
      await tester.enterText(_textField('Rooms'), '2.5');
      await _pumpFrames(tester, frames: 2);
      expect(
        tester.widget<TextFormField>(_textField('Rooms')).controller!.text,
        '25',
      );
    });

    testWidgets(
        '4. floor above total floors is blocked and clears when corrected',
        (tester) async {
      final notifier = _FakePropertyNotifier();
      await _pumpAddProperty(tester, notifier);
      await _fillStepsUpToDetails(tester);

      await tester.enterText(_textField('Monthly Rent (₹) *'), '15000');
      await tester.enterText(_textField('Floor'), '5');
      await tester.enterText(_textField('Total Floors'), '3');
      await _pumpFrames(tester, frames: 2);
      expect(find.text('Floor cannot be above total floors'), findsOneWidget);

      await tester.enterText(_textField('Total Floors'), '8');
      await _pumpFrames(tester, frames: 2);
      expect(find.text('Floor cannot be above total floors'), findsNothing);

      await _tapButton(tester, 'Next', 'Property Details');
      expect(find.text('Amenities'), findsOneWidget);
      expect(notifier.createCalls, 0);
    });

    testWidgets('5. dropdown selections are sent as backend lookup ids',
        (tester) async {
      final notifier = _FakePropertyNotifier();
      await _pumpAddProperty(tester, notifier);

      await tester.enterText(
          _textField('Property Title *'), 'Sunny PG for Men');
      await _selectDropdown(tester, 'Property Type', 'PG');
      await _selectDropdown(tester, 'Room Type', 'Shared Room');
      await _tapButton(tester, 'Next', 'Basic Information');
      expect(find.text('Location'), findsOneWidget);

      await tester.enterText(_textField('Address *'), '22 MG Road');
      await tester.enterText(_textField('City *'), 'Bengaluru');
      await tester.enterText(_textField('State *'), 'Karnataka');
      await _tapButton(tester, 'Next', 'Location');
      expect(find.text('Property Details'), findsOneWidget);

      await tester.enterText(_textField('Monthly Rent (₹) *'), '9000');
      await _tapButton(tester, 'Next', 'Property Details');
      expect(find.text('Amenities'), findsOneWidget);
      await _tapButton(tester, 'Next', 'Amenities');
      expect(find.text('Property Images'), findsOneWidget);

      await _addPhotos(tester, 4);
      await _tapButton(tester, 'Submit Property', 'Property Images');

      expect(notifier.createCalls, 1);
      final payload = notifier.createPayloads.single;
      expect(payload['property_type_id'], 4); // PG
      expect(payload['room_type_id'], 2); // Shared Room
    });

    testWidgets('6. missing photos block submit with a clear message',
        (tester) async {
      final notifier = _FakePropertyNotifier();
      await _pumpAddProperty(tester, notifier);
      await _walkWizard(tester, notifier, addPhotos: false);

      expect(notifier.createCalls, 0);
      expect(
        find.text('Add at least one photo of your property to publish it'),
        findsOneWidget,
      );
      expect(find.text('Property Images'), findsOneWidget);
    });

    testWidgets('6b. missing required photo categories block submit',
        (tester) async {
      final notifier = _FakePropertyNotifier();
      await _pumpAddProperty(tester, notifier);
      await _walkWizard(tester, notifier, photoCount: 1);

      expect(notifier.createCalls, 0);
      expect(find.textContaining('Required photo missing: Room / Bedroom'), findsOneWidget);
      expect(find.textContaining('Required photo missing: Bathroom'), findsOneWidget);
      expect(find.textContaining('Required photo missing: Kitchen'), findsOneWidget);
      expect(find.textContaining('Required photo missing: Building Front View'),
          findsNothing);
    });

    testWidgets('6c. more photos in one category than allowed block submit',
        (tester) async {
      final notifier = _FakePropertyNotifier();
      await _pumpAddProperty(tester, notifier);
      await _walkWizard(tester, notifier, submit: false);

      // Re-categorise the bedroom photo as a second building photo.
      await tester.tap(find.text('Room / Bedroom').first);
      await _pumpFrames(tester, frames: 4);
      expect(find.text('Select photo category'), findsOneWidget);
      await tester.tap(find.text('Building Front View').last);
      await _pumpFrames(tester, frames: 3);

      await _tapButton(tester, 'Submit Property', 'Property Images');
      expect(notifier.createCalls, 0);
      expect(find.textContaining('Building Front View accepts at most 1 photo'),
          findsOneWidget);
      expect(find.textContaining('Required photo missing: Room / Bedroom'), findsOneWidget);
    });

    testWidgets('6d. photos outside the backend size/format limits are blocked',
        (tester) async {
      final notifier = _FakePropertyNotifier();
      await _pumpAddProperty(tester, notifier);
      await _walkWizard(tester, notifier, addPhotos: false, submit: false);

      // One 4 KB photo and one 1.5 MB photo among valid ones.
      await _addPhotos(
        tester,
        4,
        sizes: [400 * 1024, 4 * 1024, 1500 * 1024, 400 * 1024],
      );
      await _tapButton(tester, 'Submit Property', 'Property Images');
      expect(notifier.createCalls, 0);
      expect(find.textContaining('Photo 2 (photo1.png) must be at least 300 KB'),
          findsOneWidget);
      expect(find.textContaining('Photo 3 (photo2.png) must be 1 MB or smaller'),
          findsOneWidget);
    });

    testWidgets('6e. unsupported photo file types are blocked', (tester) async {
      final notifier = _FakePropertyNotifier();
      await _pumpAddProperty(tester, notifier);
      await _walkWizard(tester, notifier, addPhotos: false, submit: false);

      await _addPhotos(tester, 4, extension: 'txt');
      await _tapButton(tester, 'Submit Property', 'Property Images');
      expect(notifier.createCalls, 0);
      expect(
        find.textContaining('must be a JPEG, PNG or WebP image'),
        findsOneWidget,
      );
    });

    testWidgets(
        '7. a valid property submits exactly once with the full contract',
        (tester) async {
      final notifier = _FakePropertyNotifier();
      await _pumpAddProperty(tester, notifier);
      await _walkWizard(tester, notifier);

      expect(notifier.createCalls, 1);
      final payload = notifier.createPayloads.single;
      expect(payload['title'], 'Sunny 2BHK Flat');
      expect(payload['address'], '22 MG Road');
      expect(payload['city'], 'Bengaluru');
      expect(payload['state'], 'Karnataka');
      expect(payload['rent_amount'], 15000.0);
      expect(payload['deposit_amount'], 30000.0);
      expect(payload['total_rooms'], 2);
      expect(payload['total_bathrooms'], 1);
      expect(payload['property_type_id'], 1); // Apartment (default)
      expect(payload['room_type_id'], 4); // 1 BHK (default)
      expect(payload['furnishing_status'], 'unfurnished');
      expect(payload['amenity_ids'], [1, 4]); // WiFi + Parking
      expect(payload.keys,
          isNot(contains('property_type')));
      expect(payload.keys, isNot(contains('room_type')));
      expect(payload.keys, isNot(contains('amenities')));
      expect(notifier.createFiles.single, hasLength(4));
      expect(notifier.createCategories.single,
          ['building', 'bedroom', 'bathroom', 'kitchen']);
      // Success pops the wizard back to the property list.
      expect(find.text('My Properties'), findsOneWidget);
    });

    testWidgets('8. double tap on submit only produces one request',
        (tester) async {
      final gate = Completer<void>();
      final notifier = _FakePropertyNotifier(gate: gate);
      await _pumpAddProperty(tester, notifier);
      await _walkWizard(tester, notifier, submit: false);

      final submit = find.widgetWithText(CustomButton, 'Submit Property');
      await tester.ensureVisible(submit);
      await tester.pump();
      // Two taps without a pump in between: the second lands on the still
      // enabled button, so only the `_loading` guard can stop it.
      await tester.tap(submit);
      await tester.tap(submit, warnIfMissed: false);
      await tester.pump();

      expect(notifier.createCalls, 1);
      gate.complete();
      await _pumpFrames(tester);
      expect(notifier.createCalls, 1);
    });

    testWidgets('9. back navigation keeps entered data', (tester) async {
      final notifier = _FakePropertyNotifier();
      await _pumpAddProperty(tester, notifier);

      await tester.enterText(
          _textField('Property Title *'), 'Sunny 2BHK Flat');
      await _tapButton(tester, 'Next', 'Basic Information');
      expect(find.text('Location'), findsOneWidget);

      await tester.enterText(_textField('Address *'), '22 MG Road');
      await _tapButton(tester, 'Back', 'Location');
      expect(find.text('Basic Information'), findsOneWidget);
      expect(find.text('Sunny 2BHK Flat'), findsOneWidget);

      await _tapButton(tester, 'Next', 'Basic Information');
      expect(find.text('Location'), findsOneWidget);
      expect(find.text('22 MG Road'), findsOneWidget);
      expect(notifier.createCalls, 0);
    });

    testWidgets('10. edit-property flow still saves through the provider',
        (tester) async {
      _useTallSurface(tester);
      final notifier = _FakePropertyNotifier();
      final router = GoRouter(
        initialLocation: '/properties',
        routes: [
          GoRoute(
              path: '/properties',
              builder: (_, __) => const Scaffold(body: Text('My Properties'))),
          GoRoute(
              path: '/edit/:id',
              builder: (_, state) =>
                  EditPropertyScreen(id: state.pathParameters['id']!)),
        ],
      );
      await tester.pumpWidget(ProviderScope(
        overrides: [propertyProvider.overrideWith((ref) => notifier)],
        child: MaterialApp.router(theme: AppTheme.lightTheme, routerConfig: router),
      ));
      await _pumpFrames(tester);
      router.push('/edit/7');
      await _pumpFrames(tester, frames: 6);

      expect(find.text('Existing 2BHK'), findsOneWidget);
      await _tapButton(tester, 'Save Changes', '');
      await _pumpFrames(tester, frames: 3);

      expect(notifier.updateCalls, ['7']);
      expect(find.text('My Properties'), findsOneWidget);
    });

    testWidgets('11. server 422 field errors are shown on the failing step',
        (tester) async {
      final notifier = _FakePropertyNotifier(
        result: const PropertyCreateResult(
          fieldErrors: {'rent_amount': 'Rent must be a positive number'},
        ),
      );
      await _pumpAddProperty(tester, notifier);
      await _walkWizard(tester, notifier);

      expect(notifier.createCalls, 1);
      expect(find.text('Property Details'), findsOneWidget);
      expect(find.text('Rent must be a positive number'), findsOneWidget);
    });
  });
}