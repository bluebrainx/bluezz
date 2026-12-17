(() => {
'use strict';
/**
 * moodé concept store: fictional products and preference-based recommendations.
 * Scores express relative fit within this collection, not measured accuracy.
 * No network requests or personal data are required.
 */
const products = [
  {
    id: 'peach',
    name: '피치 베일',
    english: 'PEACH VEIL',
    family: '프루티 플로럴',
    familyKey: 'fruity',
    price: 48000,
    volume: '50ml',
    notes: {
      top: ['백도', '베르가모트'],
      heart: ['피오니', '프리지아'],
      base: ['화이트 머스크', '시더우드'],
    },
    tags: ['말랑한 복숭아', '포근한 꽃향', '기분 좋은 달콤함'],
    description: '한 입 베어 문 백도에 여린 꽃잎을 더한, 살결처럼 부드러운 향.',
    mood: '말랑하고 사랑스러운',
    sweetness: 4,
    intensity: 3,
    color: '#F4B5A5',
    image: 'assets/peach.webp',
    story: '햇살이 스미는 오후, 잘 익은 복숭아를 나누어 먹던 순간. 싱그러운 과즙 위로 피오니와 프리지아가 피어나고, 포근한 머스크가 마지막 장면을 채웁니다.',
  },
  {
    id: 'linen',
    name: '코튼 헤이즈',
    english: 'COTTON HAZE',
    family: '클린 머스크',
    familyKey: 'clean',
    price: 46000,
    volume: '50ml',
    notes: {
      top: ['베르가모트', '알데하이드'],
      heart: ['아이리스', '은방울꽃'],
      base: ['코튼 머스크', '샌들우드'],
    },
    tags: ['깨끗한 비누향', '보송한 코튼', '은은한 데일리'],
    description: '갓 세탁한 셔츠와 맑은 아침 공기를 닮은, 보송한 머스크 향.',
    mood: '깨끗하고 편안한',
    sweetness: 1,
    intensity: 1,
    color: '#DCE7EC',
    image: 'assets/linen.webp',
    story: '창문을 열면 흰 커튼이 가볍게 부풀어 오르는 아침. 맑은 베르가모트와 섬세한 아이리스, 보송한 코튼 머스크가 익숙한 일상에 작은 여백을 만듭니다.',
  },
  {
    id: 'fig',
    name: '피그 모먼트',
    english: 'FIG MOMENT',
    family: '그린 우디',
    familyKey: 'green',
    price: 52000,
    volume: '50ml',
    notes: {
      top: ['무화과 잎', '그린 만다린'],
      heart: ['무화과', '화이트 티'],
      base: ['시더우드', '샌들우드'],
    },
    tags: ['싱그러운 무화과', '차분한 나무향', '담백한 분위기'],
    description: '무화과 잎의 푸른 기운과 부드러운 나무결이 만나는, 담백한 향.',
    mood: '차분하고 자연스러운',
    sweetness: 2,
    intensity: 3,
    color: '#CDD7B9',
    image: 'assets/fig.webp',
    story: '잠시 길을 벗어나 들어선 작은 정원. 손끝에 스친 무화과 잎과 나무 그늘 아래의 공기를 담았습니다. 초록빛 첫인상은 차분한 우디 노트로 이어집니다.',
  },
  {
    id: 'rose',
    name: '로지 아워',
    english: 'ROSY HOUR',
    family: '플로럴 머스크',
    familyKey: 'floral',
    price: 49000,
    volume: '50ml',
    notes: {
      top: ['리치', '핑크 페퍼'],
      heart: ['로즈', '매그놀리아'],
      base: ['머스크', '앰버'],
    },
    tags: ['여린 장미', '로맨틱한 잔향', '저녁의 분위기'],
    description: '리치의 투명한 달콤함 위에 장미와 머스크를 겹친, 로맨틱한 향.',
    mood: '로맨틱하고 분위기 있는',
    sweetness: 3,
    intensity: 4,
    color: '#E9BAC6',
    image: 'assets/rose.webp',
    story: '하늘이 분홍빛으로 물드는 짧은 시간. 투명한 리치와 섬세한 장미에 따뜻한 앰버를 더했습니다. 특별한 약속을 앞둔 순간의 설렘을 향으로 표현합니다.',
  },
];

const questions = [
  {
    id: 'scent',
    title: '어떤 향에 먼저 마음이 가나요?',
    subtitle: '가장 끌리는 향 하나를 골라주세요.',
    options: [
      { value: 'fruity', label: '달콤한 과일', description: '복숭아처럼 말랑하고 싱그러운 향', symbol: '◒' },
      { value: 'clean', label: '깨끗한 비누', description: '갓 세탁한 셔츠처럼 보송한 향', symbol: '◌' },
      { value: 'green', label: '푸른 잎과 나무', description: '작은 정원처럼 담백하고 차분한 향', symbol: '✺' },
      { value: 'floral', label: '부드러운 꽃', description: '장미 꽃잎처럼 여리고 로맨틱한 향', symbol: '✿' },
    ],
  },
  {
    id: 'mood',
    title: '오늘, 어떤 분위기이고 싶나요?',
    subtitle: '향으로 표현하고 싶은 나를 떠올려보세요.',
    options: [
      { value: 'soft', label: '포근하고 사랑스럽게', description: '곁에 머물고 싶은 부드러운 인상', symbol: '♡' },
      { value: 'fresh', label: '맑고 산뜻하게', description: '가볍게 시작하는 기분 좋은 하루', symbol: '✧' },
      { value: 'calm', label: '차분하고 자연스럽게', description: '담백하지만 나만의 취향이 느껴지게', symbol: '◐' },
      { value: 'romantic', label: '로맨틱하고 분위기 있게', description: '조금은 특별한 순간을 위한 인상', symbol: '✿' },
    ],
  },
  {
    id: 'occasion',
    title: '어떤 순간에 함께할 향인가요?',
    subtitle: '가장 자주 쓰고 싶은 상황을 골라주세요.',
    options: [
      { value: 'daily', label: '학교와 일상', description: '매일 편안하게 손이 가는 향', symbol: '▱' },
      { value: 'date', label: '설레는 데이트', description: '가까이에서 기억되고 싶은 순간', symbol: '♡' },
      { value: 'weekend', label: '여유로운 주말', description: '산책과 카페, 나를 위한 작은 외출', symbol: '☼' },
      { value: 'evening', label: '특별한 저녁', description: '약속 있는 날 분위기를 더하는 향', symbol: '☾' },
    ],
  },
  {
    id: 'intensity',
    title: '향은 어느 정도로 느껴지면 좋을까요?',
    subtitle: '평소 편하게 느끼는 진하기를 골라주세요.',
    options: [
      { value: 'light', label: '가까이에서 은은하게', description: '가볍고 편안한 향을 좋아해요', symbol: '◦' },
      { value: 'medium', label: '적당히 존재감 있게', description: '은은함과 또렷함 사이가 좋아요', symbol: '○' },
      { value: 'rich', label: '또렷하고 풍성하게', description: '분위기가 느껴지는 향을 좋아해요', symbol: '●' },
    ],
  },
];

// The scent family has the largest single contribution (32 points).
// The other three answers refine the order rather than being cosmetic questions.
const fit = {
  peach: {
    scent: { fruity: 32, clean: 6, green: 4, floral: 17 },
    mood: { soft: 15, fresh: 9, calm: 3, romantic: 11 },
    occasion: { daily: 8, date: 10, weekend: 9, evening: 5 },
    intensity: { light: 4, medium: 8, rich: 3 },
  },
  linen: {
    scent: { fruity: 4, clean: 32, green: 11, floral: 8 },
    mood: { soft: 11, fresh: 15, calm: 10, romantic: 3 },
    occasion: { daily: 10, date: 5, weekend: 8, evening: 2 },
    intensity: { light: 8, medium: 4, rich: 0 },
  },
  fig: {
    scent: { fruity: 11, clean: 13, green: 32, floral: 3 },
    mood: { soft: 4, fresh: 11, calm: 15, romantic: 6 },
    occasion: { daily: 8, date: 5, weekend: 10, evening: 7 },
    intensity: { light: 4, medium: 8, rich: 4 },
  },
  rose: {
    scent: { fruity: 15, clean: 8, green: 2, floral: 32 },
    mood: { soft: 10, fresh: 3, calm: 5, romantic: 15 },
    occasion: { daily: 4, date: 10, weekend: 6, evening: 10 },
    intensity: { light: 1, medium: 6, rich: 8 },
  },
};

const scentReason = {
  peach: '좋아하신 과일 향을 백도와 베르가모트 노트로 표현했어요.',
  linen: '선택하신 깨끗한 향과 코튼 머스크의 보송한 인상이 잘 어울려요.',
  fig: '좋아하신 잎과 나무의 향을 무화과 잎, 시더우드로 담았어요.',
  rose: '꽃 향을 좋아하는 취향에 로즈와 매그놀리아 노트를 추천해요.',
};

const moodReason = {
  peach: '포근하고 사랑스러운 분위기에 부드러운 피오니와 달콤한 백도가 어울려요.',
  linen: '맑고 산뜻한 분위기에 깨끗한 코튼 머스크가 어울려요.',
  fig: '차분하고 자연스러운 분위기를 그린 노트와 나무 향으로 표현해요.',
  rose: '로맨틱한 분위기를 장미와 따뜻한 앰버 노트로 더해요.',
};

const occasionReason = {
  daily: '학교와 일상에 어울리는 편안한 향을 찾으신 점을 반영했어요.',
  date: '설레는 만남에 어울릴 부드럽고 인상적인 향을 고려했어요.',
  weekend: '주말의 산책과 외출에 어울릴 여유로운 향을 고려했어요.',
  evening: '특별한 저녁에 분위기를 더할 향을 찾으신 점을 반영했어요.',
};

const intensityReason = {
  light: '가벼운 향을 원하시는 취향에 은은한 인상을 우선했어요.',
  medium: '적당한 존재감을 원하시는 취향에 중간 진하기의 향을 우선했어요.',
  rich: '또렷한 향을 원하시는 취향에 풍성한 인상의 향을 우선했어요.',
};

/**
 * @param {{scent?: string, mood?: string, occasion?: string, intensity?: string}} answers
 * @returns {Array<{product: typeof products[number], score: number, reasons: string[]}>}
 * Missing / unrecognized responses are ignored. Equal scores use catalogue order.
 */
function recommend(answers = {}) {
  const source = answers && typeof answers === 'object' ? answers : {};
  const valid = {};
  for (const question of questions) {
    const value = Object.hasOwn(source, question.id) ? source[question.id] : undefined;
    if (question.options.some(option => option.value === value)) valid[question.id] = value;
  }

  return products.map((product, index) => {
    const profile = fit[product.id];
    const score = Object.entries(valid).reduce((sum, [key, value]) => sum + profile[key][value], 0);
    const reasons = [];

    if (valid.scent === product.familyKey) reasons.push(scentReason[product.id]);
    if (valid.mood && profile.mood[valid.mood] === 15) reasons.push(moodReason[product.id]);
    if (valid.occasion && profile.occasion[valid.occasion] >= 8) reasons.push(occasionReason[valid.occasion]);
    if (valid.intensity && profile.intensity[valid.intensity] === 8) reasons.push(intensityReason[valid.intensity]);
    if (reasons.length === 0) reasons.push(product.description);

    return { product, score, reasons, index };
  })
    .sort((a, b) => b.score - a.score || a.index - b.index)
    .map(({ product, score, reasons }) => ({ product, score, reasons }));
}

window.MoodeData = { products, questions, recommend };
})();
