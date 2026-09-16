import 'package:flutter/material.dart';
import '../config/theme.dart';

class AvatarWidget extends StatelessWidget {
  final String? imageUrl;
  final String initials;
  final double radius;

  const AvatarWidget({super.key, this.imageUrl, required this.initials, this.radius = 22});

  @override
  Widget build(BuildContext context) {
    if (imageUrl != null && imageUrl!.isNotEmpty) {
      return CircleAvatar(
        radius: radius,
        backgroundImage: NetworkImage(imageUrl!),
        onBackgroundImageError: (_, __) {},
        child: imageUrl!.isEmpty ? Text(initials, style: TextStyle(fontWeight: FontWeight.bold)) : null,
      );
    }
    return CircleAvatar(
      radius: radius,
      backgroundColor: AppColors.primary.withValues(alpha: 0.1),
      child: Text(initials, style: TextStyle(
        color: AppColors.primary, fontWeight: FontWeight.bold, fontSize: radius * 0.7)),
    );
  }
}
