import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_rating_bar/flutter_rating_bar.dart';
import '../../config/theme.dart';
import '../../providers/review_provider.dart';
import '../../widgets/loading_shimmer.dart';
import '../../widgets/empty_state.dart';

class ReviewsScreen extends ConsumerStatefulWidget {
  const ReviewsScreen({super.key});

  @override
  ConsumerState<ReviewsScreen> createState() => _ReviewsScreenState();
}

class _ReviewsScreenState extends ConsumerState<ReviewsScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref.read(reviewProvider.notifier).fetchReviews();
    });
  }

  @override
  Widget build(BuildContext context) {
    final reviewState = ref.watch(reviewProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('My Reviews')),
      body: reviewState.loading
          ? const LoadingShimmer()
          : reviewState.reviews.isEmpty
              ? const EmptyState(icon: Icons.star_outline, title: 'No Reviews Yet', subtitle: 'Reviews from tenants will appear here')
              : RefreshIndicator(
                  onRefresh: () => ref.read(reviewProvider.notifier).fetchReviews(),
                  child: ListView.builder(
                    padding: const EdgeInsets.all(12),
                    itemCount: reviewState.reviews.length,
                    itemBuilder: (context, i) {
                      final r = reviewState.reviews[i];
                      return Card(
                        margin: const EdgeInsets.only(bottom: 12),
                        child: Padding(
                          padding: const EdgeInsets.all(16),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Row(
                                children: [
                                  CircleAvatar(
                                    radius: 18,
                                    backgroundColor: AppColors.primary.withValues(alpha: 0.1),
                                    child: Text(r.studentName.isNotEmpty ? r.studentName[0].toUpperCase() : '?',
                                      style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.bold)),
                                  ),
                                  const SizedBox(width: 12),
                                  Expanded(
                                    child: Column(
                                      crossAxisAlignment: CrossAxisAlignment.start,
                                      children: [
                                        Text(r.studentName, style: const TextStyle(fontWeight: FontWeight.w600)),
                                        Text(r.propertyName, style: TextStyle(fontSize: 12, color: AppColors.grey)),
                                      ],
                                    ),
                                  ),
                                ],
                              ),
                              const SizedBox(height: 8),
                              RatingBarIndicator(
                                rating: r.rating.toDouble(),
                                itemBuilder: (_, __) => const Icon(Icons.star, color: AppColors.accent),
                                itemCount: 5,
                                itemSize: 18,
                              ),
                              const SizedBox(height: 8),
                              Text(r.comment, style: TextStyle(color: AppColors.dark, fontSize: 14)),
                              if (r.hasReply) ...[
                                const SizedBox(height: 12),
                                Container(
                                  padding: const EdgeInsets.all(12),
                                  decoration: BoxDecoration(
                                    color: AppColors.lightGrey,
                                    borderRadius: BorderRadius.circular(8),
                                  ),
                                  child: Column(
                                    crossAxisAlignment: CrossAxisAlignment.start,
                                    children: [
                                      Text('Your Reply', style: TextStyle(fontSize: 12, fontWeight: FontWeight.w600, color: AppColors.grey)),
                                      const SizedBox(height: 4),
                                      Text(r.ownerReply!, style: const TextStyle(fontSize: 13)),
                                    ],
                                  ),
                                ),
                              ] else ...[
                                const SizedBox(height: 8),
                                TextButton.icon(
                                  onPressed: () => _showReplyDialog(r.id.toString()),
                                  icon: const Icon(Icons.reply, size: 18),
                                  label: const Text('Reply'),
                                ),
                              ],
                            ],
                          ),
                        ),
                      );
                    },
                  ),
                ),
    );
  }

  void _showReplyDialog(String reviewId) {
    final controller = TextEditingController();
    showDialog(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Reply to Review'),
        content: TextField(
          controller: controller,
          maxLines: 3,
          decoration: const InputDecoration(hintText: 'Write your reply...'),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          ElevatedButton(
            onPressed: () async {
              if (controller.text.isNotEmpty) {
                await ref.read(reviewProvider.notifier).replyToReview(reviewId, controller.text.trim());
                if (mounted) Navigator.pop(context);
              }
            },
            child: const Text('Reply'),
          ),
        ],
      ),
    );
  }
}
