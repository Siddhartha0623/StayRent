import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:geolocator/geolocator.dart';
import 'package:geocoding/geocoding.dart';
import 'package:image_picker/image_picker.dart';
import 'dart:io';
import '../../config/theme.dart';
import '../../providers/property_provider.dart';
import '../../services/property_service.dart';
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
  List<String> _selectedAmenities = [];
  List<File> _images = [];
  final List<String> _imageCategories = [];
  double? _latitude;
  double? _longitude;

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

  void _nextStep() {
    if (_currentStep < 4) {
      _pageController.nextPage(duration: const Duration(milliseconds: 300), curve: Curves.easeInOut);
      setState(() => _currentStep++);
    }
  }

  void _prevStep() {
    if (_currentStep > 0) {
      _pageController.previousPage(duration: const Duration(milliseconds: 300), curve: Curves.easeInOut);
      setState(() => _currentStep--);
    }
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

  Future<void> _pickImages() async {
    final picker = ImagePicker();
    final files = await picker.pickMultiImage(imageQuality: 80);
    if (files.isNotEmpty) {
      final newFiles = files.map((f) => File(f.path)).toList();
      setState(() {
        _images.addAll(newFiles);
        _imageCategories.addAll(_defaultCategoriesFor(newFiles.length));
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
      setState(() => _imageCategories[index] = selected);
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
      _imageCategories.removeAt(index);
    });
  }

  Future<void> _submit() async {
    if (_titleController.text.isEmpty || _rentController.text.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Please fill all required fields'), backgroundColor: AppColors.error));
      return;
    }
    setState(() => _loading = true);
    final data = {
      'title': _titleController.text.trim(),
      'description': _descriptionController.text.trim(),
      'property_type': _propertyType,
      'room_type': _roomType,
      'address': _addressController.text.trim(),
      'city': _cityController.text.trim(),
      'state': _stateController.text.trim(),
      'latitude': _latitude,
      'longitude': _longitude,
      'rent_amount': double.tryParse(_rentController.text) ?? 0,
      'deposit_amount': double.tryParse(_depositController.text) ?? 0,
      'available_from': _availableFrom?.toIso8601String(),
      'total_rooms': int.tryParse(_roomsController.text) ?? 1,
      'total_bathrooms': int.tryParse(_bathroomsController.text) ?? 1,
      'floor_number': int.tryParse(_floorController.text),
      'total_floors': int.tryParse(_totalFloorsController.text),
      'furnishing_status': _furnishing,
      'amenities': _selectedAmenities,
    };
    final propertyId = await ref.read(propertyProvider.notifier).createProperty(data);
    if (propertyId == null) {
      setState(() => _loading = false);
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Failed to create property'), backgroundColor: AppColors.error));
      }
      return;
    }
    if (_images.isNotEmpty) {
      try {
        final service = PropertyService();
        await service.uploadImages(propertyId.toString(), _images, categories: _imageCategories);
        await ref.read(propertyProvider.notifier).fetchMyProperties(refresh: true);
      } catch (e) {
        if (mounted) {
          ScaffoldMessenger.of(context).showSnackBar(
            SnackBar(content: Text('Property created but image upload failed: $e'), backgroundColor: AppColors.warning));
        }
      }
    }
    setState(() => _loading = false);
    if (mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Property created successfully!'), backgroundColor: AppColors.secondary));
      context.go('/home');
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
            validator: (v) => v == null || v.isEmpty ? 'Required' : null,
          ),
          const SizedBox(height: 16),
          CustomTextField(
            controller: _descriptionController,
            label: 'Description',
            maxLines: 4,
            prefixIcon: Icons.description_outlined,
          ),
          const SizedBox(height: 16),
          DropdownButtonFormField<String>(
            value: _propertyType,
            decoration: const InputDecoration(labelText: 'Property Type', prefixIcon: Icon(Icons.home_outlined)),
            items: _propertyTypes.map((t) => DropdownMenuItem(value: t, child: Text(t))).toList(),
            onChanged: (v) => setState(() => _propertyType = v!),
          ),
          const SizedBox(height: 16),
          DropdownButtonFormField<String>(
            value: _roomType,
            decoration: const InputDecoration(labelText: 'Room Type', prefixIcon: Icon(Icons.room_outlined)),
            items: _roomTypes.map((t) => DropdownMenuItem(value: t, child: Text(t))).toList(),
            onChanged: (v) => setState(() => _roomType = v!),
          ),
          const SizedBox(height: 32),
          CustomButton(text: 'Next', onPressed: _nextStep),
        ],
      ),
    );
  }

  Widget _buildLocationStep() {
    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Location', style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold)),
          const SizedBox(height: 8),
          Text('Where is your property located?', style: TextStyle(color: AppColors.grey)),
          const SizedBox(height: 24),
          CustomButton(
            text: 'Use Current Location',
            onPressed: _getCurrentLocation,
          ),
          const SizedBox(height: 16),
          CustomTextField(
            controller: _addressController,
            label: 'Address *',
            prefixIcon: Icons.location_on_outlined,
          ),
          const SizedBox(height: 16),
          Row(
            children: [
              Expanded(
                child: CustomTextField(
                  controller: _cityController,
                  label: 'City *',
                  prefixIcon: Icons.location_city_outlined,
                ),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: CustomTextField(
                  controller: _stateController,
                  label: 'State *',
                  prefixIcon: Icons.map_outlined,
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
          Row(
            children: [
              Expanded(child: CustomButton(text: 'Back', onPressed: _prevStep)),
              const SizedBox(width: 12),
              Expanded(child: CustomButton(text: 'Next', onPressed: _nextStep)),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildDetailsStep() {
    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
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
            keyboardType: TextInputType.number,
            prefixIcon: Icons.currency_rupee,
          ),
          const SizedBox(height: 16),
          CustomTextField(
            controller: _depositController,
            label: 'Security Deposit (₹)',
            keyboardType: TextInputType.number,
            prefixIcon: Icons.currency_rupee,
          ),
          const SizedBox(height: 16),
          ListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(_availableFrom != null
                ? 'Available From: ${_availableFrom!.day}/${_availableFrom!.month}/${_availableFrom!.year}'
                : 'Select Available From Date'),
            trailing: const Icon(Icons.calendar_today),
            onTap: () async {
              final date = await showDatePicker(
                context: context, initialDate: DateTime.now(),
                firstDate: DateTime.now(), lastDate: DateTime.now().add(const Duration(days: 365)),
              );
              if (date != null) setState(() => _availableFrom = date);
            },
          ),
          const Divider(),
          Row(
            children: [
              Expanded(child: CustomTextField(
                controller: _roomsController, label: 'Rooms', keyboardType: TextInputType.number)),
              const SizedBox(width: 12),
              Expanded(child: CustomTextField(
                controller: _bathroomsController, label: 'Bathrooms', keyboardType: TextInputType.number)),
            ],
          ),
          const SizedBox(height: 16),
          Row(
            children: [
              Expanded(child: CustomTextField(
                controller: _floorController, label: 'Floor', keyboardType: TextInputType.number)),
              const SizedBox(width: 12),
              Expanded(child: CustomTextField(
                controller: _totalFloorsController, label: 'Total Floors', keyboardType: TextInputType.number)),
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
            onChanged: (v) => setState(() => _furnishing = v!),
          ),
          const SizedBox(height: 32),
          Row(
            children: [
              Expanded(child: CustomButton(text: 'Back', onPressed: _prevStep)),
              const SizedBox(width: 12),
              Expanded(child: CustomButton(text: 'Next', onPressed: _nextStep)),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildAmenitiesStep() {
    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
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
                  });
                },
                selectedColor: AppColors.primary.withValues(alpha: 0.15),
              );
            }).toList(),
          ),
          const SizedBox(height: 32),
          Row(
            children: [
              Expanded(child: CustomButton(text: 'Back', onPressed: _prevStep)),
              const SizedBox(width: 12),
              Expanded(child: CustomButton(text: 'Next', onPressed: _nextStep)),
            ],
          ),
        ],
      ),
    );
  }

  Widget _buildImagesStep() {
    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Property Images', style: TextStyle(fontSize: 22, fontWeight: FontWeight.bold)),
          const SizedBox(height: 8),
          Text('Upload photos of your property', style: TextStyle(color: AppColors.grey)),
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
          const SizedBox(height: 32),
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
    );
  }
}
