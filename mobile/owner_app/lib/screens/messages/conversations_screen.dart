import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import '../../config/theme.dart';
import '../../providers/message_provider.dart';
import '../../widgets/loading_shimmer.dart';
import '../../widgets/empty_state.dart';

class ConversationsScreen extends ConsumerStatefulWidget {
  const ConversationsScreen({super.key});

  @override
  ConsumerState<ConversationsScreen> createState() => _ConversationsScreenState();
}

class _ConversationsScreenState extends ConsumerState<ConversationsScreen> {
  Timer? _pollTimer;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref.read(messageProvider.notifier).fetchConversations();
    });
    // Lightweight real-time: poll for new conversations/unread updates.
    _pollTimer = Timer.periodic(const Duration(seconds: 6), (_) {
      if (mounted) {
        ref.read(messageProvider.notifier).fetchConversations(silent: true);
      }
    });
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final msgState = ref.watch(messageProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('Messages')),
      body: msgState.loading && msgState.conversations.isEmpty
          ? const LoadingShimmer()
          : msgState.conversations.isEmpty
              ? const EmptyState(icon: Icons.chat_bubble_outline, title: 'No Messages', subtitle: 'Conversations with tenants will appear here')
              : RefreshIndicator(
                  onRefresh: () => ref.read(messageProvider.notifier).fetchConversations(),
                  child: ListView.builder(
                    itemCount: msgState.conversations.length,
                    itemBuilder: (context, i) {
                      final c = msgState.conversations[i];
                      return ListTile(
                        leading: CircleAvatar(
                          backgroundColor: AppColors.primary.withValues(alpha: 0.1),
                          child: Text(
                            c.receiverName.isNotEmpty ? c.receiverName[0].toUpperCase() : '?',
                            style: const TextStyle(color: AppColors.primary, fontWeight: FontWeight.bold),
                          ),
                        ),
                        title: Text(c.receiverName, style: const TextStyle(fontWeight: FontWeight.w600)),
                        subtitle: Text(c.lastMessage ?? 'No messages yet',
                          maxLines: 1, overflow: TextOverflow.ellipsis,
                          style: TextStyle(color: AppColors.grey, fontSize: 13)),
                        trailing: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            if (c.lastMessageTime != null)
                              Text(c.lastMessageTime!, style: TextStyle(fontSize: 11, color: AppColors.grey)),
                            if (c.unreadCount > 0) ...[
                              const SizedBox(height: 4),
                              Container(
                                padding: const EdgeInsets.all(6),
                                decoration: const BoxDecoration(
                                  color: AppColors.primary, shape: BoxShape.circle),
                                child: Text('${c.unreadCount}',
                                  style: const TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.bold)),
                              ),
                            ],
                          ],
                        ),
                        onTap: () => context.push('/chat/${c.id}'),
                      );
                    },
                  ),
                ),
    );
  }
}
