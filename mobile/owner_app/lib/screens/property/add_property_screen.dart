import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:geolocator/geolocator.dart';
import 'package:geocoding/geocoding.dart';
import 'package:image_picker/image_picker.dart';
import 'dart:io';
import '../../config/theme.dart';
import '../../providers/property_provider.dart';
import '../../widgets/custom_button.dart';
import '../../widgets/custom_text_field.dart';

class AddPropertyScreen extends ConsumerStatefulWidget {
  const AddPropertyScreen({super.key});

  @override
  ConsumerState<AddPropertyScreen> createState() => _AddPropertyScreenState();
}

class _AddPropertyScreenState extends ConsumerState<AddPropertyScreen> {
  final _pageController = PageController();
  int _currentStep = 0;
  bool _loading = false;

  static const int _stepCount = 5;
  final _formKeys = List.generate(_stepCount, (_) => GlobalKey<FormState>());

  final _titleController = TextEditingController();
  final _descriptionController = TextEditingController();
  final _addressController = TextEditingController();
  final _cityController = TextEditingController();
  final _stateController = TextEditingController();
  final _rentController = TextEditingController();
  final _depositController = TextEditingController();
  final _roomsController = TextEditingController(text: '1');
  final _bathroomsController = TextEditingController(text: '1');
  final _floorController = TextEditingController();
  final _totalFloorsController = TextEditingController();

  String _propertyType = 'Apartment';
  String _roomType = '1 BHK';
  String _furnishing = 'unfurnished';
  DateTime? _availableFrom;
  final List<String> _selectedAmenities = [];
  final List<File> _images = [];
  final List<String> _imageCategories = [];

  /// Per-photo client-side file problems, kept in step with [_images] so the
  /// rules mirroring `api/helpers/upload.php` are checked once on selection.
  final List<String?> _imageFileErrors = [];
  double? _latitude;
  double? _longitude;

  String? _dateError;
  String? _stepServerError;
  int? _stepServerErrorStep;

  /// Backend lookup ids for the dropdown options (create.php reads
  /// property_type_id / room_type_id / amenity_ids, not the label strings).
  static const Map<String, int> _propertyTypeIds = {
    'Apartment': 1, 'House': 2, 'PG': 4, 'Hostel': 5, 'Flat': 6,
  };
  static const Map<String, int> _roomTypeIds = {
    'Single Room': 1, 'Shared Room': 2, '1 RK': 3, '1 BHK': 4, '2 BHK': 5,
    '3 BHK': 6, '4 BHK': 7, 'PG': 8, 'Hostel': 9, 'Flat': 10, 'House': 11,
  };
  static const Map<String, int> _amenityIds = {
    'WiFi': 1, 'AC': 2, 'Furnished': 3, 'Parking': 4, 'Gym': 5, 'Swimming Pool': 6,
    'Security': 7, 'CCTV': 8, 'Power Backup': 9, 'Water Supply': 10, 'Gas Pipeline': 11,
    'Lift': 12, 'Garden': 13, 'Play Area': 14, 'Housekeeping': 15, 'Laundry': 16,
  };

  /// Mirrors api/helpers/upload.php: these sections must reach their minimum
  /// before a listing can be published.
  static const Map<String, int> _imageCategoryMins = {
    'building': 1, 'bedroom': 1, 'bathroom': 1, 'kitchen': 1,
    'common_area': 0, 'parking': 0, 'balcony': 0,
  };
  static const int _maxImagesTotal = 22;

  /// `PROPERTY_IMAGE_*` limits from api/helpers/upload.php.
  static const int _minImageBytes = 300 * 1024;
  static const int _maxImageBytes = 1024 * 1024;
  static const Set<String> _imageExtensions = {'.jpg', '.jpeg', '.png', '.webp'};

  static const int _maxRooms = 50;
  static const int _maxBathrooms = 50;
  static const int _maxFloors = 200;
  static const double _maxRent = 10000000;
  static const double _maxDeposit = 100000000;

  static const List<String> _imageCategoryKeys = [
    'building', 'bedroom', 'bathroom', 'kitchen', 'common_area', 'parking', 'balcony',
  ];
  static const Map<String, int> _imageCategoryCaps = {
    'building': 1, 'bedroom': 3, 'bathroom': 3, 'kitchen': 3,
    'common_area': 3, 'parking': 3, 'balcony': 3,
  };

  final _propertyTypes = ['Apartment', 'House', 'PG', 'Hostel', 'Flat'];
  final _roomTypes = ['Single Room', 'Shared Room', '1 RK', '1 BHK', '2 BHK', '3 BHK', '4 BHK', 'PG', 'Hostel', 'Flat', 'House'];
  final _furnishingOptions = ['unfurnished', 'semi_furnished', 'fully_furnished'];
  final _availableAmenities = [
    'WiFi', 'AC', 'Furnished', 'Parking', 'Gym', 'Swimming Pool',
    'Security', 'CCTV', 'Power Backup', 'Water Supply', 'Gas Pipeline',
    'Lift', 'Garden', 'Play Area', 'Housekeeping', 'Laundry',
  ];

  /// Digits with an optional single decimal of at most 2 places.
  static final _moneyFormatter = FilteringTextInputFormatter.allow(
    RegExp(r'^\d{0,9}(\.\d{0,2})?'),
  );
  static final _digitsFormatter = FilteringTextInputFormatter.digitsOnly;

  @override
  void dispose() {
    _pageController.dispose();
    _titleController.dispose();
    _descriptionController.dispose();
    _addressController.dispose();
    _cityController.dispose();
    _stateController.dispose();
    _rentController.dispose();
    _depositController.dispose();
    _roomsController.dispose();
    _bathroomsController.dispose();
    _floorController.dispose();
    _totalFloorsController.dispose();
    super.dispose();
  }

  // ─── Field validators ──────────────────────────────────────
  static String? _validateRequired(String? value, String label,
      {int min = 1, int max = 255}) {
    final text = (value ?? '').trim();
    if (text.isEmpty) return '$label is required';
    if (text.length < min) return '$label must be at least $min characters';
    if (text.length > max) return '$label must be at most $max characters';
    return null;
  }

  static String? _validateTitle(String? value) =>
      _validateRequired(value, 'Property title', min: 5, max: 100);

  static String? _validateDescription(String? value) {
    if ((value ?? '').trim().length > 1000) {
      return 'Description must be at most 1000 characters';
    }
    return null;
  }

  /// Whole-number field. `blankOk` marks it optional.
  static String? _validateCount(String? value, String label,
      {int min = 1, int max = _maxRooms, bool blankOk = false}) {
    final text = (value ?? '').trim();
    if (text.isEmpty) return blankOk ? null : '$label is required';
    final parsed = int.tryParse(text);
    if (parsed == null) return '$label must be a whole number';
    if (parsed < min || parsed > max) {
      return '$label must be between $min and $max';
    }
    return null;
  }

  /// Money field. Rent must be positive; deposit may be left blank (0).
  static String? _validateAmount(String? value, String label,
      {bool required = true, double max = _maxRent}) {
    final text = (value ?? '').trim();
    if (text.isEmpty) return required ? '$label is required' : null;
    if (!RegExp(r'^\d+(\.\d{1,2})?$').hasMatch(text)) {
      return '$label must be a number with up to 2 decimals';
    }
    final parsed = double.tryParse(text);
    if (parsed == null) return '$label must be a number';
    if (required && parsed <= 0) return '$label must be greater than 0';
    if (parsed > max) return '$label must be at most ${max.toStringAsFixed(0)}';
    return null;
  }

  /// Floor cannot be above the building's total floors.
  String? _validateFloor() => _validateCount(_floorController.text, 'Floor',
      min: 0, max: _maxFloors, blankOk: true);

  String? _validateTotalFloors() {
    final error = _validateCount(_totalFloorsController.text, 'Total floors',
        min: 1, max: _maxFloors, blankOk: true);
    if (error != null) return error;
    final floor = int.tryParse(_floorController.text.trim());
    final total = int.tryParse(_totalFloorsController.text.trim());
    if (floor != null && total != null && floor > total) {
      return 'Floor cannot be above total floors';
    }
    return null;
  }

  String? _validateDate() {
    final date = _availableFrom;
    if (date == null) return null;
    final today = _today();
    if (date.isBefore(today)) return 'Available from cannot be in the past';
    if (date.isAfter(today.add(const Duration(days: 365)))) {
      return 'Available from must be within the next 12 months';
    }
    return null;
  }

  static DateTime _today() {
    final now = DateTime.now();
    return DateTime(now.year, now.month, now.day);
  }

  /// Dropdowns must still map to a real backend lookup id.
  String? _validatePropertyType() => _propertyTypeIds.containsKey(_propertyType)
      ? null
      : 'Select a property type';

  String? _validateRoomType() => _roomTypeIds.containsKey(_roomType)
      ? null
      : 'Select a room type';

  String? _validateFurnishing() =>
      _furnishingOptions.contains(_furnishing) ? null : 'Select a furnishing option';

  String? _validateAmenities() => _selectedAmenities
      .every((a) => _amenityIds.containsKey(a))
      ? null
      : 'Remove the highlighted unsupported amenity';

  // ─── Photo rules (mirror api/helpers/upload.php) ───────────
  Map<String, int> get _imageCategoryCounts {
    final counts = <String, int>{for (final key in _imageCategoryKeys) key: 0};
    for (final category in _imageCategories) {
      if (counts.containsKey(category)) counts[category] = counts[category]! + 1;
    }
    return counts;
  }

  /// Empty when the selected photos satisfy the publish requirements.
  List<String> get _imageErrors {
    final errors = <String>[];
    if (_images.isEmpty) {
      errors.add('Add at least one photo of your property to publish it');
      return errors;
    }
    errors.addAll(_imageFileErrors.whereType<String>());
    final counts = _imageCategoryCounts;
    for (final key in _imageCategoryKeys) {
      final count = counts[key] ?? 0;
      final min = _imageCategoryMins[key] ?? 0;
      final max = _imageCategoryCaps[key] ?? 0;
      final label = _imageCategoryLabel(key);
      if (count < min) {
        errors.add('Required photo missing: $label');
      } else if (count > max) {
        errors.add('$label accepts at most $max photo${max == 1 ? '' : 's'}');
      }
    }
    if (_images.length > _maxImagesTotal) {
      errors.add('Maximum $_maxImagesTotal photos per property');
    }
    return errors;
  }

  /// Photo rules render from [_imageErrors], so this only clears a stale
  /// server error and reports whether the step can be submitted.
  bool _validateImages() {
    final valid = _imageErrors.isEmpty;
    if (_stepServerErrorStep == 4) {
      setState(() {
        _stepServerError = null;
        _stepServerErrorStep = null;
      });
    }
    return valid;
  }

  /// Shows the step's inline errors. Returns true when the step is valid.
  bool _validateStep(int step) {
    setState(() => _dateError = step == 2 ? _validateDate() : null);
    final formValid = _formKeys[step].currentState?.validate() ?? true;
    if (step == 3 && _validateAmenities() != null) {
      setState(() {
        _stepServerError = _validateAmenities();
        _stepServerErrorStep = 3;
      });
      return false;
    }
    return formValid && _dateError == null;
  }

  // ─── Step navigation ───────────────────────────────────────
  void _goToStep(int step) {
    final target = step.clamp(0, _stepCount - 1);
    if (target == _currentStep) return;
    setState(() => _currentStep = target);
    _pageController.animateToPage(
      target,
      duration: const Duration(milliseconds: 300),
      curve: Curves.easeInOut,
    );
  }

  void _nextStep() {
    if (_loading) return;
    if (!_validateStep(_currentStep)) return;
    if (_currentStep < _stepCount - 1) {
      _goToStep(_currentStep + 1);
    }
  }

  void _prevStep() {
    if (_loading) return;
    if (_currentStep > 0) {
      _goToStep(_currentStep - 1);
    }
  }

  /// Clears a step-level server error without rebuilding, for callers that are
  /// already inside their own [setState].
  void _clearStepServerErrorFields(int step) {
    if (_stepServerErrorStep == step) {
      _stepServerError = null;
      _stepServerErrorStep = null;
    }
  }

  /// Clears a step-level server error and rebuilds so a visible notice disappears.
  void _clearStepServerError(int step) {
    if (_stepServerErrorStep != step) return;
    setState(() => _clearStepServerErrorFields(step));
  }

  /// Maps a server field key to the step that owns it.
  int? _stepForServerField(String key) {
    const fieldSteps = {
      'title': 0, 'description': 0, 'property_type_id': 0, 'room_type_id': 0,
      'address': 1, 'city': 1, 'state': 1, 'latitude': 1, 'longitude': 1,
      'rent_amount': 2, 'deposit_amount': 2, 'total_rooms': 2,
      'total_bathrooms': 2, 'floor_number': 2, 'total_floors': 2,
      'available_from': 2, 'furnishing_status': 2,
      'amenity_ids': 3,
    };
    if (fieldSteps.containsKey(key)) return fieldSteps[key];
    if (key == 'images' || key.startsWith('images_')) return 4;
    if (_imageCategoryKeys.contains(key)) return 4;
    return null;
  }

  void _showServerErrors(PropertyCreateResult result) {
    final fieldErrors = result.fieldErrors;
    if (fieldErrors == null || fieldErrors.isEmpty) {
      _showError(result.message ?? 'Failed to create property');
      return;
    }
    int? firstStep;
    final messages = <String>[];
    fieldErrors.forEach((key, value) {
      messages.add('$value');
      final step = _stepForServerField(key);
      if (step != null && (firstStep == null || step < firstStep!)) {
        firstStep = step;
      }
    });
    final text = messages.join('\n');
    if (firstStep == null) {
      // Nothing to anchor inline, so surface it as a snackbar only.
      _showError(text);
      return;
    }
    final target = firstStep!;
    setState(() {
      _stepServerError = text;
      _stepServerErrorStep = target;
    });
    if (target != _currentStep) _goToStep(target);
  }

  void _showError(String message) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(message), backgroundColor: AppColors.error),
    );
  }

  Future<void> _getCurrentLocation() async {
    try {
      bool serviceEnabled = await Geolocator.isLocationServiceEnabled();
      if (!serviceEnabled) return;
      LocationPermission permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied) {
        permission = await Geolocator.requestPermission();
      }
      if (permission == LocationPermission.denied || permission == LocationPermission.deniedForever) return;
      final position = await Geolocator.getCurrentPosition(desiredAccuracy: LocationAccuracy.high);
      setState(() {
        _latitude = position.latitude;
        _longitude = position.longitude;
      });
      List<Placemark> placemarks = await placemarkFromCoordinates(position.latitude, position.longitude);
      if (placemarks.isNotEmpty) {
        final place = placemarks.first;
        _addressController.text = '${place.street}, ${place.subLocality}';
        _cityController.text = place.locality ?? '';
        _stateController.text = place.administrativeArea ?? '';
      }
    } catch (e) {
      if (mounted) ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Could not get location: $e')),
      );
    }
  }

  /// Mirrors `validatePropertyImage()` in api/helpers/upload.php so an
  /// oversized, undersized or unsupported file never reaches the API.
  String? _imageFileError(File file, int position) {
    final name = file.path.split(RegExp(r'[/\\]')).last;
    final extension = name.contains('.')
        ? '.${name.split('.').last.toLowerCase()}'
        : '';
    if (!_imageExtensions.contains(extension)) {
      return 'Photo $position ($name) must be a JPEG, PNG or WebP image';
    }
    int size;
    try {
      size = file.lengthSync();
    } catch (_) {
      return 'Photo $position ($name) could not be read';
    }
    if (size < _minImageBytes) {
      return 'Photo $position ($name) must be at least 300 KB (currently ${(size / 1024).round()} KB)';
    }
    if (size > _maxImageBytes) {
      return 'Photo $position ($name) must be 1 MB or smaller (currently ${(size / 1024 / 1024).toStringAsFixed(1)} MB)';
    }
    return null;
  }

  Future<void> _pickImages() async {
    final picker = ImagePicker();
    final files = await picker.pickMultiImage(imageQuality: 80);
    if (files.isNotEmpty) {
      final newFiles = files.map((f) => File(f.path)).toList();
      if (!mounted) return;
      setState(() {
        for (final file in newFiles) {
          final position = _images.length + 1;
          _images.add(file);
          _imageFileErrors.add(_imageFileError(file, position));
        }
        _imageCategories.addAll(_defaultCategoriesFor(newFiles.length));
        _clearStepServerErrorFields(4);
      });
    }
  }

  List<String> _defaultCategoriesFor(int count) {
    final used = <String, int>{};
    for (final key in _imageCategories) {
      used[key] = (used[key] ?? 0) + 1;
    }
    final result = <String>[];
    var i = 0;
    while (result.length < count) {
      final key = _imageCategoryKeys[i % _imageCategoryKeys.length];
      final usedCount = used[key] ?? 0;
      if (usedCount < _imageCategoryCaps[key]!) {
        result.add(key);
        used[key] = usedCount + 1;
      }
      i++;
      if (i > (count + _imageCategoryKeys.length) * _imageCategoryKeys.length) {
        break;
      }
    }
    while (result.length < count) {
      result.add('bedroom');
    }
    return result;
  }

  Future<void> _showCategoryPicker(int index) async {
    final selected = await showModalBottomSheet<String>(
      context: context,
      builder: (ctx) => SafeArea(
        child: ListView(
          shrinkWrap: true,
          children: [
            const Padding(
              padding: EdgeInsets.all(16),
              child: Text('Select photo category',
                  style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
            ),
            for (final key in _imageCategoryKeys)
              ListTile(
                title: Text(_imageCategoryLabel(key)),
                trailing: _imageCategories[index] == key
                    ? const Icon(Icons.check, color: AppColors.primary)
                    : null,
                onTap: () => Navigator.pop(ctx, key),
              ),
          ],
        ),
      ),
    );
    if (selected != null) {
      setState(() {
        _imageCategories[index] = selected;
        _clearStepServerErrorFields(4);
      });
    }
  }

  String _imageCategoryLabel(String key) {
    switch (key) {
      case 'building':
        return 'Building Front View';
      case 'bedroom':
        return 'Room / Bedroom';
      case 'bathroom':
        return 'Bathroom';
      case 'kitchen':
        return 'Kitchen';
      case 'common_area':
        return 'Common Area';
      case 'parking':
        return 'Parking';
      case 'balcony':
        return 'Balcony / Garden';
      default:
        return 'Room / Bedroom';
    }
  }

  void _removeImage(int index) {
    setState(() {
      _images.removeAt(index);
      _imageFileErrors.removeAt(index);
      _imageCategories.removeAt(index);
      _clearStepServerErrorFields(4);
    });
  }

  Map<String, dynamic> _buildPayload() {
    return {
      'title': _titleController.text.trim(),
      'description': _descriptionController.text.trim().isEmpty
          ? null
          : _descriptionController.text.trim(),
      'property_type_id': _propertyTypeIds[_propertyType],
      'room_type_id': _roomTypeIds[_roomType],
      'address': _addressController.text.trim(),
      'city': _cityController.text.trim(),
      'state': _stateController.text.trim(),
      'latitude': _latitude,
      'longitude': _longitude,
      'rent_amount': double.parse(_rentController.text.trim()),
      'deposit_amount': double.tryParse(_depositController.text.trim()) ?? 0,
      'available_from':
          _availableFrom?.toIso8601String().split('T').first,
      'total_rooms': int.parse(_roomsController.text.trim()),
      'total_bathrooms': int.parse(_bathroomsController.text.trim()),
      'floor_number': int.tryParse(_floorController.text.trim()),
      'total_floors': int.tryParse(_totalFloorsController.text.trim()),
      'furnishing_status': _furnishing,
      'amenity_ids': [
        for (final amenity in _selectedAmenities)
          if (_amenityIds.containsKey(amenity)) _amenityIds[amenity]
      ],
    };
  }

  Future<void> _submit() async {
    // A second tap while the first request is in flight must not create a
    // second property.
    if (_loading) return;

    // Validate every step in order and jump to the first one that fails so the
    // inline messages are actually visible.
    for (var step = 0; step < _stepCount; step++) {
      final valid = step == 4 ? _validateImages() : _validateStep(step);
      if (!valid) {
        _goToStep(step);
        // Photo problems are already listed inline on the images step.
        if (step != 4) _showError('Please fix the highlighted fields');
        return;
      }
    }

    setState(() => _loading = true);
    try {
      final result = await ref.read(propertyProvider.notifier).createPropertyWithImages(
            _buildPayload(),
            _images,
            categories: List<String>.from(_imageCategories),
          );
      if (!mounted) return;
      if (result.isSuccess) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(
            content: Text('Property created successfully!'),
            backgroundColor: AppColors.secondary,
          ),
        );
        context.go('/properties');
        return;
      }
      _showServerErrors(result);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Add Property')),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
            child: Row(
              children: List.generate(5, (i) => Expanded(
                child: Container(
                  height: 4,
                  margin: EdgeInsets.only(right: i < 4 ? 8 : 0),
                  decoration: BoxDecoration(
                    color: i <= _currentStep ? AppColors.primary : AppColors.lightGrey,
                    borderRadius: BorderRadius.circular(2),
                  ),
                ),
              )),
            ),
          ),
          Expanded(
            child: PageView(
              controller: _pageController,
              physics: const NeverScrollableScrollPhysics(),
              children: [
                _buildBasicInfoStep(),
                _buildLocationStep(),
                _buildDetailsStep(),
                _buildAmenitiesStep(),
                _buildImagesStep(),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _buildBasicInfoStep() {
    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Form(
        key: _formKeys[0],
        child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Basic Information', style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold)),
          const SizedBox(height: 8),
          Text('Tell us about your property', style: TextStyle(color: AppColors.grey)),
          const SizedBox(height: 24),
          CustomTextField(
            controller: _titleController,
            label: 'Property Title *',
            prefixIcon: Icons.title,
            validator: _validateTitle,
            onChanged: (_) => _clearStepServerError(0),
          ),
          const SizedBox(height: 16),
          CustomTextField(
            controller: _descriptionController,
            label: 'Description',
            maxLines: 4,
            prefixIcon: Icons.description_outlined,
            validator: _validateDescription,
          ),
          const SizedBox(height: 16),
          DropdownButtonFormField<String>(
            value: _propertyType,
            decoration: const InputDecoration(labelText: 'Property Type', prefixIcon: Icon(Icons.home_outlined)),
            items: _propertyTypes.map((t) => DropdownMenuItem(value: t, child: Text(t))).toList(),
            validator: (_) => _validatePropertyType(),
            onChanged: (v) => setState(() {
              if (v != null) _propertyType = v;
              _clearStepServerErrorFields(0);
            }),
          ),
          const SizedBox(height: 16),
          DropdownButtonFormField<String>(
            value: _roomType,
            decoration: const InputDecoration(labelText: 'Room Type', prefixIcon: Icon(Icons.room_outlined)),
            items: _roomTypes.map((t) => DropdownMenuItem(value: t, child: Text(t))).toList(),
            validator: (_) => _validateRoomType(),
            onChanged: (v) => setState(() {
              if (v != null) _roomType = v;
              _clearStepServerErrorFields(0);
            }),
          ),
          const SizedBox(height: 32),
          if (_stepServerErrorStep == 0 && _stepServerError != null) ...[
            _ValidationNotice(message: _stepServerError!),
            const SizedBox(height: 16),
          ],
          CustomButton(text: 'Next', onPressed: _nextStep),
        ],
      ),
      ),
    );
  }

  Widget _buildLocationStep() {
    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Form(
        key: _formKeys[1],
        child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Location', style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold)),
          const SizedBox(height: 8),
          Text('Where is your property located?', style: TextStyle(color: AppColors.grey)),
          const SizedBox(height: 24),
          CustomButton(
            text: 'Use Current Location',
            onPressed: _loading ? null : _getCurrentLocation,
          ),
          const SizedBox(height: 16),
          CustomTextField(
            controller: _addressController,
            label: 'Address *',
            prefixIcon: Icons.location_on_outlined,
            validator: (v) => _validateRequired(v, 'Address', min: 5, max: 255),
            onChanged: (_) => _clearStepServerError(1),
          ),
          const SizedBox(height: 16),
          Row(
            children: [
              Expanded(
                child: CustomTextField(
                  controller: _cityController,
                  label: 'City *',
                  prefixIcon: Icons.location_city_outlined,
                  validator: (v) => _validateRequired(v, 'City', min: 2, max: 100),
                  onChanged: (_) => _clearStepServerError(1),
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: CustomTextField(
                  controller: _stateController,
                  label: 'State *',
                  prefixIcon: Icons.map_outlined,
                  validator: (v) => _validateRequired(v, 'State', min: 2, max: 100),
                  onChanged: (_) => _clearStepServerError(1),
                ),
              ),
            ],
          ),
          if (_latitude != null && _longitude != null) ...[
            const SizedBox(height: 12),
            Text('📍 Lat: ${_latitude!.toStringAsFixed(4)}, Lng: ${_longitude!.toStringAsFixed(4)}',
              style: TextStyle(color: AppColors.secondary, fontSize: 13)),
          ],
          const SizedBox(height: 32),
          if (_stepServerErrorStep == 1 && _stepServerError != null) ...[
            _ValidationNotice(message: _stepServerError!),
            const SizedBox(height: 16),
          ],
          Row(
            children: [
              Expanded(child: CustomButton(text: 'Back', onPressed: _prevStep)),
              const SizedBox(width: 12),
              Expanded(child: CustomButton(text: 'Next', onPressed: _nextStep)),
            ],
          ),
        ],
      ),
      ),
    );
  }

  Widget _buildDetailsStep() {
    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Form(
        key: _formKeys[2],
        child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Property Details', style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold)),
          const SizedBox(height: 8),
          Text('Set pricing and specifications', style: TextStyle(color: AppColors.grey)),
          const SizedBox(height: 24),
          CustomTextField(
            controller: _rentController,
            label: 'Monthly Rent (₹) *',
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            prefixIcon: Icons.currency_rupee,
            inputFormatters: [_moneyFormatter],
            validator: (v) => _validateAmount(v, 'Monthly rent'),
            onChanged: (_) => _clearStepServerError(2),
          ),
          const SizedBox(height: 16),
          CustomTextField(
            controller: _depositController,
            label: 'Security Deposit (₹)',
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            prefixIcon: Icons.currency_rupee,
            inputFormatters: [_moneyFormatter],
            validator: (v) => _validateAmount(v, 'Security deposit', required: false, max: _maxDeposit),
            onChanged: (_) => _clearStepServerError(2),
          ),
          const SizedBox(height: 16),
          ListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(_availableFrom != null
                ? 'Available From: ${_availableFrom!.day}/${_availableFrom!.month}/${_availableFrom!.year}'
                : 'Select Available From Date'),
            trailing: const Icon(Icons.calendar_today),
            onTap: _loading
                ? null
                : () async {
                    final now = _today();
                    final date = await showDatePicker(
                      context: context, initialDate: now,
                      firstDate: now, lastDate: now.add(const Duration(days: 365)),
                    );
                    if (date != null) {
                      setState(() {
                        _availableFrom = date;
                        _dateError = null;
                        _clearStepServerErrorFields(2);
                      });
                    }
                  },
          ),
          if (_dateError != null) ...[
            _ValidationNotice(message: _dateError!),
            const SizedBox(height: 12),
          ],
          const Divider(),
          Row(
            children: [
              Expanded(child: CustomTextField(
                controller: _roomsController, label: 'Rooms', keyboardType: TextInputType.number,
                inputFormatters: [_digitsFormatter],
                validator: (v) => _validateCount(v, 'Rooms', max: _maxRooms),
                onChanged: (_) => _clearStepServerError(2))),
              const SizedBox(width: 12),
              Expanded(child: CustomTextField(
                controller: _bathroomsController, label: 'Bathrooms', keyboardType: TextInputType.number,
                inputFormatters: [_digitsFormatter],
                validator: (v) => _validateCount(v, 'Bathrooms', max: _maxBathrooms),
                onChanged: (_) => _clearStepServerError(2))),
            ],
          ),
          const SizedBox(height: 16),
          Row(
            children: [
              Expanded(child: CustomTextField(
                controller: _floorController, label: 'Floor', keyboardType: TextInputType.number,
                inputFormatters: [_digitsFormatter],
                validator: (_) => _validateFloor(),
                onChanged: (_) => _formKeys[2].currentState?.validate())),
              const SizedBox(width: 12),
              Expanded(child: CustomTextField(
                controller: _totalFloorsController, label: 'Total Floors', keyboardType: TextInputType.number,
                inputFormatters: [_digitsFormatter],
                validator: (_) => _validateTotalFloors(),
                onChanged: (_) => _formKeys[2].currentState?.validate())),
            ],
          ),
          const SizedBox(height: 16),
          DropdownButtonFormField<String>(
            value: _furnishing,
            decoration: const InputDecoration(labelText: 'Furnishing'),
            items: _furnishingOptions.map((f) => DropdownMenuItem(
              value: f,
              child: Text(f.replaceAll('_', ' ').split(' ').map(
                (w) => w[0].toUpperCase() + w.substring(1)).join(' ')),
            )).toList(),
            validator: (_) => _validateFurnishing(),
            onChanged: (v) => setState(() {
              if (v != null) _furnishing = v;
              _clearStepServerErrorFields(2);
            }),
          ),
          const SizedBox(height: 32),
          if (_stepServerErrorStep == 2 && _stepServerError != null) ...[
            _ValidationNotice(message: _stepServerError!),
            const SizedBox(height: 16),
          ],
          Row(
            children: [
              Expanded(child: CustomButton(text: 'Back', onPressed: _prevStep)),
              const SizedBox(width: 12),
              Expanded(child: CustomButton(text: 'Next', onPressed: _nextStep)),
            ],
          ),
        ],
      ),
      ),
    );
  }

  Widget _buildAmenitiesStep() {
    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Form(
        key: _formKeys[3],
        child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Amenities', style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold)),
          const SizedBox(height: 8),
          Text('Select amenities available at your property', style: TextStyle(color: AppColors.grey)),
          const SizedBox(height: 24),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: _availableAmenities.map((amenity) {
              final selected = _selectedAmenities.contains(amenity);
              return FilterChip(
                label: Text(amenity),
                selected: selected,
                onSelected: (val) {
                  setState(() {
                    if (val) {
                      _selectedAmenities.add(amenity);
                    } else {
                      _selectedAmenities.remove(amenity);
                    }
                    _clearStepServerErrorFields(3);
                  });
                },
                selectedColor: AppColors.primary.withValues(alpha: 0.15),
              );
            }).toList(),
          ),
          const SizedBox(height: 32),
          if (_stepServerErrorStep == 3 && _stepServerError != null) ...[
            _ValidationNotice(message: _stepServerError!),
            const SizedBox(height: 16),
          ],
          Row(
            children: [
              Expanded(child: CustomButton(text: 'Back', onPressed: _prevStep)),
              const SizedBox(width: 12),
              Expanded(child: CustomButton(text: 'Next', onPressed: _nextStep)),
            ],
          ),
        ],
      ),
      ),
    );
  }

  Widget _buildImagesStep() {
    final imageErrors = _imageErrors;
    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Form(
        key: _formKeys[4],
        child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Property Images', style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold)),
          const SizedBox(height: 8),
          const Text('Upload photos of your property', style: TextStyle(color: AppColors.grey)),
          const SizedBox(height: 12),
          const Text('At least one Building Front View, Room / Bedroom, Bathroom and Kitchen photo is required.',
              style: TextStyle(color: AppColors.grey, fontSize: 13)),
          const SizedBox(height: 24),
          GridView.builder(
            shrinkWrap: true,
            physics: const NeverScrollableScrollPhysics(),
            gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
              crossAxisCount: 3, crossAxisSpacing: 8, mainAxisSpacing: 8),
            itemCount: _images.length + 1,
            itemBuilder: (context, i) {
              if (i == _images.length) {
                return GestureDetector(
                  onTap: _pickImages,
                  child: Container(
                    decoration: BoxDecoration(
                      border: Border.all(color: AppColors.grey.withValues(alpha: 0.3)),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: const Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      children: [
                        Icon(Icons.add_photo_alternate_outlined, size: 32, color: AppColors.grey),
                        SizedBox(height: 4),
                        Text('Add', style: TextStyle(color: AppColors.grey, fontSize: 12)),
                      ],
                    ),
                  ),
                );
              }
              return Stack(
                children: [
                  Positioned.fill(
                    child: GestureDetector(
                      onTap: () => _showCategoryPicker(i),
                      child: ClipRRect(
                        borderRadius: BorderRadius.circular(12),
                        child: Image.file(_images[i], fit: BoxFit.cover, width: double.infinity),
                      ),
                    ),
                  ),
                  Positioned(
                    left: 0,
                    right: 0,
                    bottom: 0,
                    child: GestureDetector(
                      onTap: () => _showCategoryPicker(i),
                      child: Container(
                        padding: const EdgeInsets.symmetric(vertical: 3, horizontal: 6),
                        decoration: const BoxDecoration(
                          color: Colors.black54,
                          borderRadius: BorderRadius.vertical(bottom: Radius.circular(12)),
                        ),
                        child: Text(
                          _imageCategoryLabel(_imageCategories[i]),
                          textAlign: TextAlign.center,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(color: Colors.white, fontSize: 10),
                        ),
                      ),
                    ),
                  ),
                  Positioned(
                    top: 4,
                    right: 4,
                    child: GestureDetector(
                      onTap: () => _removeImage(i),
                      child: Container(
                        padding: const EdgeInsets.all(4),
                        decoration: const BoxDecoration(
                          color: AppColors.error,
                          shape: BoxShape.circle,
                        ),
                        child: const Icon(Icons.close, size: 16, color: Colors.white),
                      ),
                    ),
                  ),
                ],
              );
            },
          ),
          if (imageErrors.isNotEmpty) ...[
            const SizedBox(height: 16),
            _ValidationNotice(message: imageErrors.join('\n')),
          ],
          const SizedBox(height: 32),
          if (_stepServerErrorStep == 4 && _stepServerError != null) ...[
            _ValidationNotice(message: _stepServerError!),
            const SizedBox(height: 16),
          ],
          Row(
            children: [
              Expanded(child: CustomButton(text: 'Back', onPressed: _prevStep)),
              const SizedBox(width: 12),
              Expanded(child: CustomButton(
                text: 'Submit Property',
                isLoading: _loading,
                onPressed: _submit,
              )),
            ],
          ),
        ],
      ),
      ),
    );
  }
}

/// Inline, non-blocking validation feedback (mirrors the dashboard's error
/// banner styling) used for the date, photos and server-reported errors.
class _ValidationNotice extends StatelessWidget {
  final String message;

  const _ValidationNotice({required this.message});

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: AppColors.error.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.error.withValues(alpha: 0.3)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Icon(Icons.error_outline, size: 18, color: AppColors.error),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              message,
              style: const TextStyle(color: AppColors.error, fontSize: 13),
            ),
          ),
        ],
      ),
    );
  }
}

