class OwnerVerification {
  final int id;
  final int userId;
  final String? governmentIdType;
  final String? governmentIdNumber;
  final String? governmentIdPhoto;
  final String? ownershipProofPhoto;
  final String policeVerificationStatus;
  final String? policeVerificationDoc;
  final String? verifiedAt;
  final String createdAt;
  final String updatedAt;

  OwnerVerification({
    required this.id,
    required this.userId,
    this.governmentIdType,
    this.governmentIdNumber,
    this.governmentIdPhoto,
    this.ownershipProofPhoto,
    this.policeVerificationStatus = 'pending',
    this.policeVerificationDoc,
    this.verifiedAt,
    required this.createdAt,
    required this.updatedAt,
  });

  factory OwnerVerification.fromJson(Map<String, dynamic> json) {
    return OwnerVerification(
      id: json['id'] ?? 0,
      userId: json['user_id'] ?? 0,
      governmentIdType: json['government_id_type'],
      governmentIdNumber: json['government_id_number'],
      governmentIdPhoto: json['government_id_photo'],
      ownershipProofPhoto: json['ownership_proof_photo'],
      policeVerificationStatus: json['police_verification_status'] ?? 'pending',
      policeVerificationDoc: json['police_verification_doc'],
      verifiedAt: json['verified_at'],
      createdAt: json['created_at'] ?? '',
      updatedAt: json['updated_at'] ?? '',
    );
  }

  Map<String, dynamic> toJson() => {
    'government_id_type': governmentIdType,
    'government_id_number': governmentIdNumber,
    'government_id_photo': governmentIdPhoto,
    'ownership_proof_photo': ownershipProofPhoto,
  };

  String get statusLabel {
    switch (policeVerificationStatus) {
      case 'verified': return 'Verified';
      case 'rejected': return 'Rejected';
      default: return 'Pending';
    }
  }

  bool get isVerified => policeVerificationStatus == 'verified';
}
