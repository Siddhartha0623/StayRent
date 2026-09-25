import 'dart:async';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../config/theme.dart';
import '../../providers/message_provider.dart';
import '../../providers/auth_provider.dart';
import '../../utils/formatters.dart';
import '../../widgets/empty_state.dart';

class ChatScreen extends ConsumerStatefulWidget {
  final String conversationId;
  final String? receiverId;
  const ChatScreen({super.key, required this.conversationId, this.receiverId});

  @override
  ConsumerState<ChatScreen> createState() => _ChatScreenState();
}

class _ChatScreenState extends ConsumerState<ChatScreen> {
  final _messageController = TextEditingController();
  final _scrollController = ScrollController();
  final _messageFocus = FocusNode();
  bool _dismissedKeyboardByBack = false;
  Timer? _pollTimer;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      ref.read(messageProvider.notifier).fetchMessages(widget.conversationId);
    });
    // Lightweight real-time: poll for new messages while this chat is open.
    _pollTimer =
        Timer.periodic(const Duration(seconds: 4), (_) => _pollMessages());
  }

  Future<void> _pollMessages() async {
    if (!mounted) return;
    final previous = ref.read(messageProvider).currentMessages.length;
    await ref
        .read(messageProvider.notifier)
        .fetchMessages(widget.conversationId, silent: true);
    if (!mounted) return;
    if (ref.read(messageProvider).currentMessages.length > previous) {
      _scrollToBottom();
    }
  }

  @override
  void dispose() {
    _pollTimer?.cancel();
    _messageController.dispose();
    _scrollController.dispose();
    _messageFocus.dispose();
    super.dispose();
  }

  void _scrollToBottom() {
    if (_scrollController.hasClients) {
      Future.delayed(const Duration(milliseconds: 100), () {
        _scrollController.animateTo(
          _scrollController.position.maxScrollExtent,
          duration: const Duration(milliseconds: 300),
          curve: Curves.easeOut,
        );
      });
    }
  }

  Future<void> _sendMessage() async {
    final text = _messageController.text.trim();
    if (text.isEmpty) return;

    final msgState = ref.read(messageProvider);
    String receiverId = widget.receiverId ?? '';
    for (final c in msgState.conversations) {
      if (c.id == widget.conversationId && c.otherUserId.isNotEmpty) {
        receiverId = c.otherUserId;
        break;
      }
    }

    _messageController.clear();
    ref.read(messageProvider.notifier).sendMessage(
          receiverId: receiverId,
          message: text,
        );
    _scrollToBottom();
  }

  @override
  Widget build(BuildContext context) {
    final msgState = ref.watch(messageProvider);
    final authState = ref.watch(authProvider);
    final currentUserId = authState.user?.id ?? '';

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (didPop) return;
        final keyboardOpen = MediaQuery.of(context).viewInsets.bottom > 0;
        if (_dismissedKeyboardByBack && !keyboardOpen) {
          _dismissedKeyboardByBack = false;
          Navigator.of(context).pop();
        } else if (keyboardOpen) {
          FocusManager.instance.primaryFocus?.unfocus();
          _dismissedKeyboardByBack = true;
        } else {
          Navigator.of(context).pop();
        }
      },
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Chat'),
          leading: IconButton(
            icon: const Icon(Icons.arrow_back_ios),
            onPressed: () {
              ref.read(messageProvider.notifier).clearMessages();
              Navigator.pop(context);
            },
          ),
        ),
        body: Column(
          children: [
            Expanded(
              child: msgState.isLoadingMessages
                  ? const Center(child: CircularProgressIndicator())
                  : msgState.currentMessages.isEmpty
                      ? const EmptyState(
                          icon: Icons.chat_bubble_outline,
                          title: 'Start Conversation',
                          message: 'Send a message to get started',
                        )
                      : ListView.builder(
                          controller: _scrollController,
                          padding: const EdgeInsets.all(16),
                          itemCount: msgState.currentMessages.length,
                          itemBuilder: (context, index) {
                            final msg = msgState.currentMessages[index];
                            final isMine = msg.senderId == currentUserId;
                            return _buildMessageBubble(
                                msg.content, isMine, msg.createdAt);
                          },
                        ),
            ),
            _buildInputBar(msgState.isSending),
          ],
        ),
      ),
    );
  }

  Widget _buildMessageBubble(String text, bool isMine, DateTime time) {
    return Align(
      alignment: isMine ? Alignment.centerRight : Alignment.centerLeft,
      child: Container(
        margin: const EdgeInsets.only(bottom: 8),
        padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
        constraints: BoxConstraints(
          maxWidth: MediaQuery.of(context).size.width * 0.75,
        ),
        decoration: BoxDecoration(
          color: isMine ? AppColors.primary : Theme.of(context).cardTheme.color,
          borderRadius: BorderRadius.only(
            topLeft: const Radius.circular(16),
            topRight: const Radius.circular(16),
            bottomLeft: Radius.circular(isMine ? 16 : 4),
            bottomRight: Radius.circular(isMine ? 4 : 16),
          ),
          border: isMine
              ? null
              : Border.all(
                  color: Theme.of(context).dividerTheme.color ??
                      AppColors.borderLight,
                ),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            Text(
              text,
              style: TextStyle(
                color: isMine
                    ? Colors.white
                    : Theme.of(context).textTheme.bodyMedium?.color,
              ),
            ),
            const SizedBox(height: 4),
            Text(
              Formatters.formatTime(time),
              style: TextStyle(
                fontSize: 10,
                color: isMine ? Colors.white70 : AppColors.textHintLight,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _buildInputBar(bool isSending) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      decoration: BoxDecoration(
        color: Theme.of(context).scaffoldBackgroundColor,
        boxShadow: [
          BoxShadow(
            color: Colors.black.withValues(alpha: 0.05),
            blurRadius: 10,
            offset: const Offset(0, -2),
          ),
        ],
      ),
      child: SafeArea(
        child: Row(
          children: [
            Expanded(
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                decoration: BoxDecoration(
                  color: Theme.of(context).cardTheme.color,
                  borderRadius: BorderRadius.circular(24),
                  border: Border.all(
                    color: Theme.of(context).dividerTheme.color ??
                        AppColors.borderLight,
                  ),
                ),
                child: TextField(
                  controller: _messageController,
                  focusNode: _messageFocus,
                  decoration: const InputDecoration(
                    hintText: 'Type a message...',
                    border: InputBorder.none,
                    contentPadding: EdgeInsets.symmetric(vertical: 10),
                  ),
                  maxLines: null,
                  textInputAction: TextInputAction.send,
                  onSubmitted: (_) => _sendMessage(),
                ),
              ),
            ),
            const SizedBox(width: 8),
            CircleAvatar(
              backgroundColor: AppColors.primary,
              child: isSending
                  ? const SizedBox(
                      width: 20,
                      height: 20,
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        color: Colors.white,
                      ),
                    )
                  : IconButton(
                      icon:
                          const Icon(Icons.send, color: Colors.white, size: 20),
                      onPressed: _sendMessage,
                    ),
            ),
          ],
        ),
      ),
    );
  }
}
