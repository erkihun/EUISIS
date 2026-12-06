/**
 * Public Global ID Checker — Amharic.
 *
 * Key structure mirrors en/idChecker.ts exactly.
 */
export default {
    title: 'ዓለም አቀፍ የመታወቂያ አረጋጋጭ',
    subtitle: 'የሠራተኛ መታወቂያ ካርድ ያረጋግጡ። የካርዱ ባለቤት ማረጋገጫውን መፍቀድ አለበት።',

    scanEmployeeId: 'የሠራተኛ መታወቂያ ይስካኑ',
    startCamera: 'ካሜራ ያስጀምሩ',
    stopCamera: 'ካሜራ ያቁሙ',
    cameraError: 'ካሜራውን ማስጀመር አልተቻለም። በምትኩ ከታች የካርድ ቶከኑን ያስገቡ።',
    startingCamera: 'ካሜራ በማስጀመር ላይ…',
    cameraIdle: 'ካሜራው ጠፍቷል። የካርድ QR ኮድ ለመቃኘት ያስጀምሩት።',
    cameraPermissionDenied: 'የካሜራ ፈቃድ ተከልክሏል። የካሜራ መዳረሻ ይፍቀዱ፣ ወይም ከታች የካርድ ቶከኑን ያስገቡ።',
    cameraNotFound: 'በዚህ መሣሪያ ላይ ካሜራ አልተገኘም። በምትኩ ከታች የካርድ ቶከኑን ያስገቡ።',
    cameraInUse: 'ካሜራው በሌላ መተግበሪያ እየተጠቀመ ነው። ዘግተው እንደገና ይሞክሩ።',
    cameraInsecureOrigin: 'የQR ቅኝት ደህንነቱ የተጠበቀ (https) ግንኙነት ይፈልጋል። በምትኩ ከታች የካርድ ቶከኑን ያስገቡ።',
    cameraUnsupported: 'ይህ ብራውዘር ካሜራ መጠቀም አይችልም። ገጹን በChrome ወይም በSafari ይክፈቱ፣ ወይም ከታች የካርድ ቶከኑን ያስገቡ።',
    cameraInAppBrowser: 'ካሜራው በዚህ መተግበሪያ ውስጣዊ ብራውዘር ውስጥ አይሰራም። ገጹን በChrome ወይም በSafari ይክፈቱ (ሜኑ → በብራውዘር ይክፈቱ)፣ ወይም ከታች የካርድ ቶከኑን ያስገቡ።',
    enterCardToken: 'ወይም የካርድ ቶከን ያስገቡ',
    or: 'ወይም',
    scannerUnavailable: 'የካሜራ ስካነሩን መጫን አልተቻለም። በምትኩ ከታች የካርድ ቶከኑን ያስገቡ።',
    loadingScanner: 'ስካነር በመጫን ላይ…',
    scanAgain: 'እንደገና ይስካኑ',
    scanAnotherCard: 'ሌላ ካርድ ያረጋግጡ',
    toggleTorch: 'ብርሃን አብራ/አጥፋ',
    verifying: 'በማረጋገጥ ላይ…',
    checkCard: 'ካርድ ያረጋግጡ',

    cardStatus: 'የካርድ ሁኔታ',
    cardDetected: 'ካርድ ተገኝቷል። ለማረጋገጥ ኮድ ይላኩ።',
    cardFoundNoInfo: 'የሠራተኛው ዝርዝር የሚታየው የካርዱ ባለቤት ማረጋገጫውን ሲፈቅድ ብቻ ነው።',
    cardNotActive: 'ይህ ካርድ ሊረጋገጥ አይችልም።',

    otpExplainer:
        'የአንድ ጊዜ ኮድ ወደ ካርዱ ባለቤት የተመዘገበ ኢሜይልና ስልክ ይላካል። ለመቀጠል ኮዱን ከእሳቸው ይጠይቁ።',
    sendOtp: 'ኮድ ይላኩ',
    sending: 'በመላክ ላይ…',
    enterOtp: 'ኮድ ያስገቡ',
    verifyOtp: 'ኮድ ያረጋግጡ',
    resendOtp: 'ኮዱን እንደገና ይላኩ',

    otpSent: 'ኮዱ ወደ ሠራተኛው የተመዘገበ ኢሜይልና ስልክ ተልኳል',
    verificationSuccessful: 'ማረጋገጫው ተሳክቷል',
    verificationFailed: 'ማረጋገጫው አልተሳካም',
    cannotVerifyCard: 'ይህ ካርድ ሊረጋገጥ አይችልም',
    otpExpired: 'የኮዱ ጊዜ አልፏል',
    tooManyAttempts: 'በጣም ብዙ ሙከራዎች',
    tooManyRequests: 'በጣም ብዙ ጥያቄዎች። እባክዎ ቆይተው ይሞክሩ።',

    verifiedDetails: 'የተረጋገጠ የሠራተኛ ዝርዝር',
    fullName: 'ሙሉ ስም',
    employeeNumber: 'የሠራተኛ ቁጥር',
    organization: 'ተቋም',
    organizationUnit: 'የሥራ ክፍል',
    position: 'የሥራ መደብ',
    cardNumber: 'የካርድ ቁጥር',
    issuedAt: 'የተሰጠበት ቀን',
    expiresAt: 'የሚያበቃበት ቀን',
    verifiedAt: 'የማረጋገጫ ሰዓት',
    privacyNote: 'የመገናኛ መረጃ፣ የመታወቂያ ቁጥርና ሌሎች የግል መረጃዎች እዚህ ፈጽሞ አይታዩም።',

    status_active: 'ንቁ',
    status_expired: 'ጊዜው ያለፈበት',
    status_revoked: 'የተሻረ',
    status_lost: 'ጠፍቷል ተብሎ የተመዘገበ',
    status_replaced: 'የተተካ',
    status_inactive: 'ንቁ ያልሆነ',
    status_invalid: 'ትክክል ያልሆነ',
};
