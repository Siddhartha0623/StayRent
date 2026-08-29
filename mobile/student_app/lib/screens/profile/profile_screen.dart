import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:url_launcher/url_launcher.dart';
import '../../config/constants.dart';
import '../../config/theme.dart';
import '../../providers/auth_provider.dart';
import '../../widgets/avatar_widget.dart';

class ProfileScreen extends ConsumerWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final authState = ref.watch(authProvider);
    final user = authState.user;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Profile'),
        automaticallyImplyLeading: false,
      ),
      body: SingleChildScrollView(
        padding: const EdgeInsets.all(16),
        child: Column(
          children: [
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(24),
              decoration: BoxDecoration(
                color: Theme.of(context).cardTheme.color,
                borderRadius: BorderRadius.circular(16),
                border: Border.all(
                  color: Theme.of(context).dividerTheme.color ?? AppColors.borderLight,
                ),
              ),
              child: Column(
                children: [
                  AvatarWidget(
                    imageUrl: user?.profilePhoto,
                    name: user?.name ?? 'U',
                    radius: 40,
                    showBorder: true,
                    borderColor: AppColors.primary,
                  ),
                  const SizedBox(height: 12),
                  Text(
                    user?.name ?? 'Student',
                    style: Theme.of(context).textTheme.headlineSmall,
                  ),
                  const SizedBox(height: 4),
                  Text(
                    user?.email ?? '',
                    style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                          color: Theme.of(context).textTheme.bodySmall?.color,
                        ),
                  ),
                  if (user?.phone.isNotEmpty == true) ...[
                    const SizedBox(height: 4),
                    Text(
                      user!.phone,
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                  ],
                  const SizedBox(height: 8),
                  if (user?.isVerified == true)
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
                      decoration: BoxDecoration(
                        color: AppColors.successLight,
                        borderRadius: BorderRadius.circular(20),
                      ),
                      child: const Row(
                        mainAxisSize: MainAxisSize.min,
                        children: [
                          Icon(Icons.verified, size: 16, color: AppColors.success),
                          SizedBox(width: 4),
                          Text(
                            'Verified',
                            style: TextStyle(
                              color: AppColors.success,
                              fontSize: 12,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ],
                      ),
                    ),
                ],
              ),
            ),
            const SizedBox(height: 16),
            _buildMenuItem(
              context,
              icon: Icons.edit,
              title: 'Edit Profile',
              onTap: () => context.push('/edit-profile'),
            ),
            _buildMenuItem(
              context,
              icon: Icons.bookmark_outline,
              title: 'My Bookings',
              onTap: () => context.go('/bookings'),
            ),
            _buildMenuItem(
              context,
              icon: Icons.favorite_outline,
              title: 'My Favorites',
              onTap: () => context.push('/favorites'),
            ),
            _buildMenuItem(
              context,
              icon: Icons.chat_bubble_outline,
              title: 'Messages',
              onTap: () => context.push('/conversations'),
            ),
            _buildMenuItem(
              context,
              icon: Icons.build_circle_outlined,
              title: 'My Services',
              onTap: () => context.push('/my-services'),
            ),
            _buildMenuItem(
              context,
              icon: Icons.emergency,
              title: 'Emergency Contacts',
              onTap: () => context.push('/emergency-contacts'),
              iconColor: AppColors.error,
            ),
            _buildMenuItem(
              context,
              icon: Icons.sos,
              title: 'Emergency SOS',
              onTap: () => context.push('/emergency'),
              iconColor: AppColors.error,
            ),
            _buildMenuItem(
              context,
              icon: Icons.report_outlined,
              title: 'Complaints',
              onTap: () => context.push('/complaints'),
            ),
            const SizedBox(height: 8),
            _buildMenuItem(
              context,
              icon: Icons.info_outline,
              title: 'About',
              onTap: () {
                showAboutDialog(
                  context: context,
                  applicationName: 'StayRent',
                  applicationVersion: '1.0.0',
                  applicationIcon: const Icon(Icons.home, color: AppColors.primary, size: 32),
                  children: const [
                    Text('Find your perfect student accommodation near your campus.'),
                  ],
                );
              },
            ),
            _buildMenuItem(
              context,
              icon: Icons.help_outline,
              title: 'Help & Support',
              onTap: () => context.push('/help-support'),
            ),
            _buildMenuItem(
              context,
              icon: Icons.language,
              title: 'Web Page',
              onTap: () => _openWebPage(),
            ),
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              child: OutlinedButton.icon(
                onPressed: () async {
                  final confirm = await showDialog<bool>(
                    context: context,
                    builder: (ctx) => AlertDialog(
                      title: const Text('Logout'),
                      content: const Text('Are you sure you want to logout?'),
                      actions: [
                        TextButton(
                          onPressed: () => Navigator.pop(ctx, false),
                          child: const Text('Cancel'),
                        ),
                        TextButton(
                          onPressed: () => Navigator.pop(ctx, true),
                          child: const Text('Logout',
                              style: TextStyle(color: AppColors.error)),
                        ),
                      ],
                    ),
                  );
                  if (confirm == true && context.mounted) {
                    ref.read(authProvider.notifier).logout();
                    context.go('/login');
                  }
                },
                icon: const Icon(Icons.logout, color: AppColors.error),
                label: const Text('Logout', style: TextStyle(color: AppColors.error)),
                style: OutlinedButton.styleFrom(
                  side: const BorderSide(color: AppColors.error),
                  padding: const EdgeInsets.symmetric(vertical: 14),
                  shape: RoundedRectangleBorder(
                    borderRadius: BorderRadius.circular(12),
                  ),
                ),
              ),
            ),
            const SizedBox(height: 24),
          ],
        ),
      ),
    );
  }

  Future<void> _openWebPage() async {
    final uri = Uri.parse(ApiConstants.websiteUrl);
    if (await canLaunchUrl(uri)) {
      await launchUrl(uri, mode: LaunchMode.externalApplication);
    }
  }

  Widget _buildMenuItem(
    BuildContext context, {
    required IconData icon,
    required String title,
    required VoidCallback onTap,
    Color? iconColor,
  }) {
    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      child: ListTile(
        onTap: onTap,
        contentPadding: const EdgeInsets.symmetric(horizontal: 16),
        leading: Icon(icon, color: iconColor ?? AppColors.primary),
        title: Text(title, style: Theme.of(context).textTheme.bodyLarge),
        trailing: const Icon(Icons.chevron_right, color: AppColors.textHintLight),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
        tileColor: Theme.of(context).cardTheme.color,
      ),
    );
  }
}
