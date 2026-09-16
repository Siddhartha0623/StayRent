import 'package:flutter/material.dart';
import '../config/theme.dart';

class AmenitySelector extends StatelessWidget {
  final List<String> selected;
  final Function(List<String>) onChanged;

  static const allAmenities = [
    'WiFi', 'AC', 'Furnished', 'Parking', 'Gym', 'Swimming Pool',
    'Security', 'CCTV', 'Power Backup', 'Water Supply', 'Gas Pipeline',
    'Lift', 'Garden', 'Play Area', 'Housekeeping', 'Laundry',
  ];

  const AmenitySelector({super.key, required this.selected, required this.onChanged});

  @override
  Widget build(BuildContext context) {
    return Wrap(
      spacing: 8,
      runSpacing: 8,
      children: allAmenities.map((amenity) {
        final isSelected = selected.contains(amenity);
        return FilterChip(
          label: Text(amenity),
          selected: isSelected,
          onSelected: (val) {
            final updated = List<String>.from(selected);
            if (val) updated.add(amenity);
            else updated.remove(amenity);
            onChanged(updated);
          },
          selectedColor: AppColors.primary.withValues(alpha: 0.15),
        );
      }).toList(),
    );
  }
}
