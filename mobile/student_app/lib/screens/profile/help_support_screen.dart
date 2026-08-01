import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../config/theme.dart';

class HelpSupportScreen extends StatelessWidget {
  const HelpSupportScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Help & Support')),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('Frequently Asked Questions', style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: 16),
            _buildFaqItem(
              context,
              question: 'How do I book a property?',
              answer:
                  'Navigate to any property listing, tap "Book Now" at the bottom, select your move-in date, and submit the booking request. The owner will review and confirm your booking.',
            ),
            _buildFaqItem(
              context,
              question: 'How do I report an issue with a property?',
              answer:
                  'Go to Profile > Complaints and tap the + button to file a new complaint. Select the target type, provide the property or booking ID, and describe the issue in detail.',
            ),
            _buildFaqItem(
              context,
              question: 'Can I cancel a booking?',
              answer:
                  'Yes, you can cancel a booking from the My Bookings section. Cancellation policies depend on the property owner\'s terms. Check your booking details for the cancellation window.',
            ),
            _buildFaqItem(
              context,
              question: 'How do I add a property to favorites?',
              answer:
                  'Tap the heart icon on any property card in the home feed or search results to save it to your favorites. You can view all your saved properties from Profile > My Favorites.',
            ),
            _buildFaqItem(
              context,
              question: 'How do I use the Emergency SOS feature?',
              answer:
                  'Navigate to Profile > Emergency SOS and tap the SOS button to immediately alert your designated emergency contacts with your current location. Make sure your contacts are set up in Emergency Contacts first.',
            ),
            _buildFaqItem(
              context,
              question: 'How do I contact the property owner?',
              answer:
                  'You can message the property owner directly from the property detail screen by tapping the chat icon. This will open a conversation thread with the owner.',
            ),
            const SizedBox(height: 24),
            Text('Need More Help?', style: Theme.of(context).textTheme.titleLarge),
            const SizedBox(height: 8),
            Text(
              'If your question isn\'t covered above, you can reach out to our support team.',
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                    color: Theme.of(context).textTheme.bodySmall?.color,
                  ),
            ),
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              child: OutlinedButton.icon(
                onPressed: () => context.push('/complaints'),
                icon: const Icon(Icons.support_agent, color: AppColors.primary),
                label: const Text('Contact Support'),
                style: OutlinedButton.styleFrom(
                  padding: const EdgeInsets.symmetric(vertical: 14),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(12),
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildFaqItem(
    BuildContext context, {
    required String question,
    required String answer,
  }) {
    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      decoration: BoxDecoration(
        color: Theme.of(context).cardTheme.color,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(
          color: Theme.of(context).dividerTheme.color ?? AppColors.borderLight,
        ),
      ),
      child: Theme(
        data: Theme.of(context).copyWith(dividerColor: Colors.transparent),
        child: ExpansionTile(
          tilePadding: const EdgeInsets.symmetric(horizontal: 16),
          childrenPadding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          title: Text(
            question,
            style: Theme.of(context).textTheme.bodyLarge?.copyWith(
                  fontWeight: FontWeight.w600,
                ),
          ),
          iconColor: AppColors.primary,
          children: [
            Text(
              answer,
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                    color: Theme.of(context).textTheme.bodySmall?.color,
                    height: 1.5,
                  ),
            ),
          ],
        ),
      ),
    );
  }
}
