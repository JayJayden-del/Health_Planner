-- Health Planner Oracle Database 23ai Free 스키마 및 저장 프로시저
-- 실행 방법: FREEPDB1의 HEALTH_PLANNER 계정으로 NLS_LANG=AMERICAN_AMERICA.AL32UTF8 환경에서 실행

-- 초기 일일 건강 기록 테이블 (프로젝트 규칙에 따라 날짜·숫자 모두 VARCHAR2 문자열 저장)
CREATE TABLE daily_logs (
    record_date VARCHAR2(10 CHAR) NOT NULL,
    sleep_minutes VARCHAR2(5 CHAR),
    water_ml VARCHAR2(10 CHAR),
    exercise_minutes VARCHAR2(5 CHAR),
    CONSTRAINT daily_logs_pk PRIMARY KEY (record_date),
    CONSTRAINT daily_logs_record_date_format CHECK (
        REGEXP_LIKE(record_date, '^[1-9][0-9]{3}-(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$')
    ),
    CONSTRAINT daily_logs_sleep_minutes_format CHECK (
        sleep_minutes IS NULL OR (REGEXP_LIKE(sleep_minutes, '^[0-9]+$') AND TO_NUMBER(sleep_minutes) <= 65535)
    ),
    CONSTRAINT daily_logs_water_ml_format CHECK (
        water_ml IS NULL OR (REGEXP_LIKE(water_ml, '^[0-9]+$') AND TO_NUMBER(water_ml) <= 4294967295)
    ),
    CONSTRAINT daily_logs_exercise_minutes_format CHECK (
        exercise_minutes IS NULL OR (REGEXP_LIKE(exercise_minutes, '^[0-9]+$') AND TO_NUMBER(exercise_minutes) <= 65535)
    )
);

-- 회원 계정 테이블
-- 기존 아이디 전용 계정(이메일 NULL)과 이메일 인증 완료 계정(아이디+이메일)을 모두 허용
CREATE TABLE users (
    id VARCHAR2(12 CHAR) NOT NULL,
    username VARCHAR2(24 CHAR) NULL,
    email VARCHAR2(254 CHAR) NULL,
    password_hash VARCHAR2(255 CHAR) NOT NULL,
    created_at VARCHAR2(26 CHAR) NOT NULL,
    email_verified_at VARCHAR2(26 CHAR) NULL,
    CONSTRAINT users_pk PRIMARY KEY (id),
    CONSTRAINT users_username_unique UNIQUE (username),
    CONSTRAINT users_email_unique UNIQUE (email),
    CONSTRAINT users_verified_identity CHECK (
        (username IS NOT NULL AND email IS NULL AND email_verified_at IS NULL)
        OR (email IS NOT NULL AND email_verified_at IS NOT NULL)
    )
);

-- 로그인·회원가입 요청 빈도 제한(10분 창 기준) 테이블
CREATE TABLE auth_limits (
    request_key VARCHAR2(24 CHAR) NOT NULL,
    window_start VARCHAR2(12 CHAR) NOT NULL,
    attempts VARCHAR2(2 CHAR) NOT NULL,
    CONSTRAINT auth_limits_pk PRIMARY KEY (request_key)
);

CREATE INDEX auth_limits_window ON auth_limits (window_start);

-- 식사 기록 테이블 (익명 쿠키 기반 legacy owner_key와 계정 owner_id 지원)
CREATE TABLE food_entries (
    id VARCHAR2(32 CHAR) NOT NULL,
    owner_key VARCHAR2(64 CHAR) NULL,
    owner_id VARCHAR2(12 CHAR) NULL,
    record_date VARCHAR2(10 CHAR) NOT NULL,
    food_name VARCHAR2(100 CHAR) NOT NULL,
    grams VARCHAR2(6 CHAR) NOT NULL,
    kcal_per_100g VARCHAR2(5 CHAR) NOT NULL,
    calories VARCHAR2(6 CHAR) NOT NULL,
    created_at VARCHAR2(26 CHAR) NOT NULL,
    CONSTRAINT food_entries_pk PRIMARY KEY (id),
    CONSTRAINT food_entries_account FOREIGN KEY (owner_id) REFERENCES users (id)
);

CREATE INDEX food_entries_day ON food_entries (owner_key, record_date, created_at);
CREATE INDEX food_entries_account_day ON food_entries (owner_id, record_date, created_at);

-- 운동 기록 테이블 (MET 기반 소모 칼로리 추정치 저장)
CREATE TABLE exercise_entries (
    id VARCHAR2(32 CHAR) NOT NULL,
    owner_key VARCHAR2(64 CHAR) NULL,
    owner_id VARCHAR2(12 CHAR) NULL,
    record_date VARCHAR2(10 CHAR) NOT NULL,
    activity VARCHAR2(100 CHAR) NOT NULL,
    minutes VARCHAR2(4 CHAR) NOT NULL,
    weight_kg VARCHAR2(5 CHAR) NOT NULL,
    met VARCHAR2(4 CHAR) NOT NULL,
    calories VARCHAR2(6 CHAR) NOT NULL,
    created_at VARCHAR2(26 CHAR) NOT NULL,
    CONSTRAINT exercise_entries_pk PRIMARY KEY (id),
    CONSTRAINT exercise_entries_account FOREIGN KEY (owner_id) REFERENCES users (id)
);

CREATE INDEX exercise_entries_day ON exercise_entries (owner_key, record_date, created_at);
CREATE INDEX exercise_entries_account_day ON exercise_entries (owner_id, record_date, created_at);

-- 공개 문의사항 게시판 테이블 (한글 2,000자 = 최대 6,000바이트 저장을 위해 body는 CLOB 사용)
CREATE TABLE inquiries (
    id VARCHAR2(32 CHAR) NOT NULL,
    owner_id VARCHAR2(12 CHAR) NULL,
    title VARCHAR2(100 CHAR) NOT NULL,
    body CLOB NOT NULL,
    created_at VARCHAR2(26 CHAR) NOT NULL,
    CONSTRAINT inquiries_pk PRIMARY KEY (id),
    CONSTRAINT inquiries_account FOREIGN KEY (owner_id) REFERENCES users (id)
);

CREATE INDEX inquiries_timeline ON inquiries (created_at, id);

-- 음식 카탈로그 테이블 (기본 식품 g 입력 + 프랜차이즈 배달 음식 수량 자동 계산)
-- id: 메뉴 고유 키(f001~), food_key: 같은 브랜드끼리 통일된 키(dominos, mcdonalds 등)
CREATE TABLE food_items (
    id VARCHAR2(12 CHAR) NOT NULL,
    food_key VARCHAR2(32 CHAR) NOT NULL,
    group_key VARCHAR2(24 CHAR) NOT NULL,
    group_label VARCHAR2(80 CHAR) NOT NULL,
    calc_mode VARCHAR2(16 CHAR) NOT NULL,
    name VARCHAR2(100 CHAR) NOT NULL,
    unit VARCHAR2(16 CHAR) NULL,
    default_servings VARCHAR2(6 CHAR) NULL,
    presets VARCHAR2(40 CHAR) NULL,
    serving_grams VARCHAR2(6 CHAR) NULL,
    serving_kcal VARCHAR2(6 CHAR) NULL,
    kcal_per_100g VARCHAR2(5 CHAR) NOT NULL,
    note VARCHAR2(255 CHAR) NULL,
    sort_order VARCHAR2(4 CHAR) NOT NULL,
    created_at VARCHAR2(26 CHAR) NOT NULL,
    CONSTRAINT food_items_pk PRIMARY KEY (id),
    CONSTRAINT food_items_brand_name_uq UNIQUE (food_key, name),
    CONSTRAINT food_items_mode_check CHECK (calc_mode IN ('grams', 'serving'))
);

CREATE INDEX food_items_brand ON food_items (food_key);
CREATE INDEX food_items_order ON food_items (sort_order, id);

CREATE OR REPLACE PROCEDURE sp_list_food_items (
    p_cursor OUT SYS_REFCURSOR
)
AUTHID CURRENT_USER
AS
    -- 목적: 식사 기록 화면과 저장 처리에서 사용할 전체 음식 목록을 정렬 순서대로 반환한다.
    -- 매개변수: p_cursor (OUT SYS_REFCURSOR) - 정렬된 음식 카탈로그 결과 커서
    -- 보안: AUTHID CURRENT_USER로 호출자 권한(예: HEALTH_PLANNER_APP의 SELECT 권한)으로 실행한다.
BEGIN
    OPEN p_cursor FOR
        SELECT
            id,
            food_key,
            group_key,
            group_label,
            calc_mode,
            name,
            unit,
            default_servings,
            presets,
            serving_grams,
            serving_kcal,
            kcal_per_100g,
            note,
            sort_order
        FROM food_items
        ORDER BY TO_NUMBER(sort_order) ASC, id ASC;
END sp_list_food_items;
/

CREATE OR REPLACE PROCEDURE sp_upsert_food_item (
    p_id               IN VARCHAR2,
    p_food_key         IN VARCHAR2,
    p_group_key        IN VARCHAR2,
    p_group_label      IN VARCHAR2,
    p_calc_mode        IN VARCHAR2,
    p_name             IN VARCHAR2,
    p_unit             IN VARCHAR2,
    p_default_servings IN VARCHAR2,
    p_presets          IN VARCHAR2,
    p_serving_grams    IN VARCHAR2,
    p_serving_kcal     IN VARCHAR2,
    p_kcal_per_100g    IN VARCHAR2,
    p_note             IN VARCHAR2,
    p_sort_order       IN VARCHAR2
)
AUTHID CURRENT_USER
AS
    -- 목적: food_items 테이블에 새 음식을 추가하거나 동일 ID 항목의 정보를 갱신(MERGE)한다.
    -- p_id: 메뉴 고유 ID(예: f001) / p_food_key: 브랜드 통일 키(예: basic, kyochon, dominos, mcdonalds)
    -- p_group_key, p_group_label: 카테고리 키 및 화면 <optgroup> 표시명
    -- p_calc_mode: 계산 방식('grams' = g 입력, 'serving' = 수량 자동 계산)
    -- p_unit, p_default_servings, p_presets: 수량 단위, 기본 수량, 빠른 선택 버튼 목록(쉼표 구분)
    -- p_serving_grams, p_serving_kcal, p_kcal_per_100g: 1단위 공식 중량·열량 및 100g당 열량
    -- p_note, p_sort_order: 공식 영양성분 출처 안내 문구 및 목록 정렬 순서
BEGIN
    MERGE INTO food_items t
    USING (SELECT p_id AS id FROM DUAL) s
       ON (t.id = s.id)
    WHEN MATCHED THEN
        -- 기존 메뉴가 있으면 브랜드 키와 영양·표시 정보를 최신 값으로 갱신
        UPDATE SET
            t.food_key         = p_food_key,
            t.group_key        = p_group_key,
            t.group_label      = p_group_label,
            t.calc_mode        = p_calc_mode,
            t.name             = p_name,
            t.unit             = p_unit,
            t.default_servings = p_default_servings,
            t.presets          = p_presets,
            t.serving_grams    = p_serving_grams,
            t.serving_kcal     = p_serving_kcal,
            t.kcal_per_100g    = p_kcal_per_100g,
            t.note             = p_note,
            t.sort_order       = p_sort_order
    WHEN NOT MATCHED THEN
        -- 신규 메뉴 추가 (등록 시각은 현재 시각 문자열로 기록)
        INSERT (
            id, food_key, group_key, group_label, calc_mode, name,
            unit, default_servings, presets, serving_grams, serving_kcal,
            kcal_per_100g, note, sort_order, created_at
        ) VALUES (
            p_id, p_food_key, p_group_key, p_group_label, p_calc_mode, p_name,
            p_unit, p_default_servings, p_presets, p_serving_grams, p_serving_kcal,
            p_kcal_per_100g, p_note, p_sort_order, TO_CHAR(SYSTIMESTAMP, 'YYYY-MM-DD HH24:MI:SS')
        );
END sp_upsert_food_item;
/

CREATE OR REPLACE PROCEDURE sp_seed_food_items
AUTHID CURRENT_USER
AS
    -- 목적: 기본 식품 8종(USDA SR28)과 주요 프랜차이즈 배달 음식 19종(총 27종)을 초기 적재한다.
    -- 특징: sp_upsert_food_item을 호출하므로 반복 실행해도 중복 없이 안전하게 갱신된다.
BEGIN
    -- 기본 식품 8종 (USDA SR28, 100g 기준)
    sp_upsert_food_item('f001', 'basic', 'basic', '기본 식품 (g 입력)', 'grams', '흰쌀밥', NULL, NULL, NULL, NULL, NULL, '130', NULL, '0010');
    sp_upsert_food_item('f002', 'basic', 'basic', '기본 식품 (g 입력)', 'grams', '구운 닭가슴살', NULL, NULL, NULL, NULL, NULL, '165', NULL, '0020');
    sp_upsert_food_item('f003', 'basic', 'basic', '기본 식품 (g 입력)', 'grams', '삶은 달걀', NULL, NULL, NULL, NULL, NULL, '155', NULL, '0030');
    sp_upsert_food_item('f004', 'basic', 'basic', '기본 식품 (g 입력)', 'grams', '바나나', NULL, NULL, NULL, NULL, NULL, '89', NULL, '0040');
    sp_upsert_food_item('f005', 'basic', 'basic', '기본 식품 (g 입력)', 'grams', '사과 (껍질 포함)', NULL, NULL, NULL, NULL, NULL, '52', NULL, '0050');
    sp_upsert_food_item('f006', 'basic', 'basic', '기본 식품 (g 입력)', 'grams', '구운 고구마', NULL, NULL, NULL, NULL, NULL, '90', NULL, '0060');
    sp_upsert_food_item('f007', 'basic', 'basic', '기본 식품 (g 입력)', 'grams', '전지우유', NULL, NULL, NULL, NULL, NULL, '61', NULL, '0070');
    sp_upsert_food_item('f008', 'basic', 'basic', '기본 식품 (g 입력)', 'grams', '삶은 브로콜리', NULL, NULL, NULL, NULL, NULL, '35', NULL, '0080');

    -- 배달 치킨 프랜차이즈 3종 (공식 100g당 열량 × 1마리 기준 중량 환산)
    sp_upsert_food_item('f009', 'kyochon', 'chicken', '배달 치킨 (마리 단위)', 'serving', '교촌치킨 허니콤보', '마리', '0.5', '0.5,1', '880', '2816', '320', '교촌치킨 공식 100g당 320kcal · 1마리 원료육 880g 기준', '0110');
    sp_upsert_food_item('f010', 'bbq', 'chicken', '배달 치킨 (마리 단위)', 'serving', 'BBQ 황금올리브치킨', '마리', '0.5', '0.5,1', '750', '1903', '253.7', 'BBQ 공식 100g당 253.7kcal · 1마리 완제품 약 750g 기준', '0120');
    sp_upsert_food_item('f011', 'bhc', 'chicken', '배달 치킨 (마리 단위)', 'serving', 'BHC 뿌링클', '마리', '0.5', '0.5,1', '900', '3106', '345.1', '100g당 345.1kcal · 1마리 약 900g 기준', '0130');

    -- 배달 피자 3종 (도미노피자 코리아 공식 오리지널 L 1조각 기준)
    sp_upsert_food_item('f012', 'dominos', 'pizza', '배달 피자 (도미노 L 오리지널 · 조각 단위)', 'serving', '도미노피자 포테이토 L', '조각', '2', '1,2,3,4', '150', '388.5', '259', '도미노피자 공식 오리지널 L 1조각(150g) · 388.5kcal 기준', '0210');
    sp_upsert_food_item('f013', 'dominos', 'pizza', '배달 피자 (도미노 L 오리지널 · 조각 단위)', 'serving', '도미노피자 슈퍼디럭스 L', '조각', '2', '1,2,3,4', '148.1', '349.4', '235.9', '도미노피자 공식 오리지널 L 1조각(148.1g) · 349.4kcal 기준', '0220');
    sp_upsert_food_item('f014', 'dominos', 'pizza', '배달 피자 (도미노 L 오리지널 · 조각 단위)', 'serving', '도미노피자 페퍼로니 L', '조각', '2', '1,2,3,4', '114.4', '327.9', '286.6', '도미노피자 공식 오리지널 L 1조각(114.4g) · 327.9kcal 기준', '0230');

    -- 배달 버거·사이드 8종 (각 브랜드 공식 단품 1개 기준)
    sp_upsert_food_item('f015', 'mcdonalds', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '맥도날드 빅맥', '개', '1', '0.5,1,2', '228', '510', '223.7', '한국맥도날드 공식 단품 1개(228g) · 510kcal 기준', '0310');
    sp_upsert_food_item('f016', 'mcdonalds', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '맥도날드 맥스파이시 상하이 버거', '개', '1', '0.5,1,2', '200', '445', '222.5', '한국맥도날드 공식 단품 1개(200g) · 445kcal 기준', '0320');
    sp_upsert_food_item('f017', 'mcdonalds', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '맥도날드 후렌치 후라이 M', '개', '1', '0.5,1,2', '114', '324', '284.2', '한국맥도날드 공식 미디엄 1개(114g) · 324kcal 기준', '0330');
    sp_upsert_food_item('f018', 'burgerking', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '버거킹 와퍼', '개', '1', '0.5,1,2', '278', '619', '222.7', '버거킹 단품 1개(278g) · 619kcal 기준', '0340');
    sp_upsert_food_item('f019', 'burgerking', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '버거킹 와퍼주니어', '개', '1', '0.5,1,2', '158', '376', '238', '버거킹 공식 단품 1개(158g) · 376kcal 기준', '0350');
    sp_upsert_food_item('f020', 'momstouch', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '맘스터치 싸이버거', '개', '1', '0.5,1,2', '230', '594', '258.3', '맘스터치 단품 1개(230g) · 594kcal 기준', '0360');
    sp_upsert_food_item('f021', 'lotteria', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '롯데리아 리아 불고기', '개', '1', '0.5,1,2', '192', '462', '240.6', '롯데리아 단품 1개(192g) · 462kcal 기준', '0370');
    sp_upsert_food_item('f022', 'lotteria', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '롯데리아 리아 새우', '개', '1', '0.5,1,2', '179', '473', '264.2', '롯데리아 단품 1개(179g) · 473kcal 기준', '0380');

    -- 배달 샌드위치·카페 5종 (써브웨이 15cm 기본 / 스타벅스 Tall 기준)
    sp_upsert_food_item('f023', 'subway', 'cafe', '배달 샌드위치·카페 (개·잔 단위)', 'serving', '써브웨이 에그마요 15cm', '개', '1', '0.5,1,2', '220', '416', '189.1', '써브웨이 공식 15cm 기본(치즈·소스 제외, 약 220g) · 416kcal 기준', '0410');
    sp_upsert_food_item('f024', 'subway', 'cafe', '배달 샌드위치·카페 (개·잔 단위)', 'serving', '써브웨이 로스트 치킨 15cm', '개', '1', '0.5,1,2', '224', '300', '133.9', '써브웨이 공식 15cm 기본(치즈·소스 제외, 약 224g) · 300kcal 기준', '0420');
    sp_upsert_food_item('f025', 'subway', 'cafe', '배달 샌드위치·카페 (개·잔 단위)', 'serving', '써브웨이 이탈리안 비엠티 15cm', '개', '1', '0.5,1,2', '222', '388', '174.8', '써브웨이 공식 15cm 기본(치즈·소스 제외, 약 222g) · 388kcal 기준', '0430');
    sp_upsert_food_item('f026', 'starbucks', 'cafe', '배달 샌드위치·카페 (개·잔 단위)', 'serving', '스타벅스 아이스 아메리카노 Tall', '잔', '1', '1,2', '355', '10', '2.8', '스타벅스 코리아 공식 Tall(355ml) · 10kcal 기준', '0440');
    sp_upsert_food_item('f027', 'starbucks', 'cafe', '배달 샌드위치·카페 (개·잔 단위)', 'serving', '스타벅스 아이스 카페 라떼 Tall', '잔', '1', '1,2', '355', '120', '33.8', '스타벅스 코리아 공식 Tall(355ml, 일반 우유) · 120kcal 기준', '0450');

    COMMIT;
END sp_seed_food_items;
/

-- 초기 음식 카탈로그 적재 실행
BEGIN
    sp_seed_food_items;
END;
/
