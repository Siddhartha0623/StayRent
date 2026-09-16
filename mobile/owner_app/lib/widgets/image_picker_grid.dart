import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'dart:io';
import '../config/theme.dart';

class ImagePickerGrid extends StatelessWidget {
  final List<File> images;
  final Function(List<File>) onImagesChanged;

  const ImagePickerGrid({super.key, required this.images, required this.onImagesChanged});

  @override
  Widget build(BuildContext context) {
    return GridView.builder(
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
        crossAxisCount: 3, crossAxisSpacing: 8, mainAxisSpacing: 8),
      itemCount: images.length + 1,
      itemBuilder: (context, i) {
        if (i == images.length) {
          return GestureDetector(
            onTap: () async {
              final picker = ImagePicker();
              final files = await picker.pickMultiImage(imageQuality: 80);
              if (files.isNotEmpty) {
                onImagesChanged([...images, ...files.map((f) => File(f.path))]);
              }
            },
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
                  Text('Add Photo', style: TextStyle(color: AppColors.grey, fontSize: 11)),
                ],
              ),
            ),
          );
        }
        return Stack(
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(12),
              child: Image.file(images[i], fit: BoxFit.cover, width: double.infinity),
            ),
            Positioned(
              top: 4, right: 4,
              child: GestureDetector(
                onTap: () {
                  final updated = List<File>.from(images)..removeAt(i);
                  onImagesChanged(updated);
                },
                child: Container(
                  padding: const EdgeInsets.all(4),
                  decoration: const BoxDecoration(color: AppColors.error, shape: BoxShape.circle),
                  child: const Icon(Icons.close, size: 14, color: Colors.white),
                ),
              ),
            ),
          ],
        );
      },
    );
  }
}
