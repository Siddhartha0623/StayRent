import 'package:flutter/material.dart';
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
              question: 'How do I add a new property?',
              answer:
                  'Tap the + button on the home screen or go to Add Property from the menu. Fill in the property details, upload photos, set pricing, and publish your listing.',
            ),
            _buildFaqItem(
              context,
              question: 'How do I manage bookings?',
              answer:
                  'Go to the Bookings tab to view all booking requests. You can approve or reject each request, and view booking details including tenant information and dates.',
            ),
            _buildFaqItem(
              context,
              question: 'How do I reply to a review?',
              answer:
                  'Navigate to Profile > Reviews to see reviews for your properties. Tap the reply icon on any review to respond to tenant feedback.',
            ),
            _buildFaqItem(
              context,
              question: 'How do I update my property listing?',
              answer:
                  'Go to My Properties, select the property you want to edit, and tap the edit icon. You can update details, photos, pricing, and availability.',
            ),
            _buildFaqItem(
              context,
              question: 'How does subscription work?',
              answer:
                  'StayRent offers subscription plans that give you access to premium features like priority listing placement and analytics. Go to Profile > Subscription to view plans.',
            ),
            _buildFaqItem(
              context,
              question: 'How do I get verified?',
              answer:
                  'Go to Profile > Verification and submit your identity documents. Our team will review and verify your account within 24-48 hours.',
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
                onPressed: () {
                  ScaffoldMessenger.of(context).showSnackBar(
                    const SnackBar(content: Text('Support email: support@stayrent.com')),
                  );
                },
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
          color: Theme.of(context).dividerTheme.color ?? AppColors.lightGrey,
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
