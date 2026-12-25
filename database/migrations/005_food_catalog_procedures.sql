CREATE TABLE IF NOT EXISTS health_planner.food_items (
    food_key VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    group_key VARCHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    group_label VARCHAR(80) NOT NULL,
    mode VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    name VARCHAR(100) NOT NULL,
    unit VARCHAR(16) NULL,
    default_servings VARCHAR(6) NULL,
    presets VARCHAR(40) NULL,
    serving_grams VARCHAR(6) NULL,
    serving_kcal VARCHAR(6) NULL,
    kcal_per_100g VARCHAR(5) NOT NULL,
    note VARCHAR(255) NULL,
    sort_order VARCHAR(4) NOT NULL,
    created_at VARCHAR(26) NOT NULL,
    INDEX food_items_order (sort_order, food_key),
    CONSTRAINT food_items_mode_check CHECK (mode IN ('grams', 'serving'))
);

DROP PROCEDURE IF EXISTS health_planner.sp_list_food_items;
DROP PROCEDURE IF EXISTS health_planner.sp_upsert_food_item;
DROP PROCEDURE IF EXISTS health_planner.sp_seed_food_items;

DELIMITER //

CREATE PROCEDURE health_planner.sp_list_food_items()
SQL SECURITY INVOKER
BEGIN
    SELECT
        food_key,
        group_key,
        group_label,
        mode,
        name,
        unit,
        default_servings,
        presets,
        serving_grams,
        serving_kcal,
        kcal_per_100g,
        note,
        sort_order
    FROM health_planner.food_items
    ORDER BY CAST(sort_order AS UNSIGNED) ASC, food_key ASC;
END//

CREATE PROCEDURE health_planner.sp_upsert_food_item(
    IN p_food_key VARCHAR(64),
    IN p_group_key VARCHAR(24),
    IN p_group_label VARCHAR(80),
    IN p_mode VARCHAR(16),
    IN p_name VARCHAR(100),
    IN p_unit VARCHAR(16),
    IN p_default_servings VARCHAR(6),
    IN p_presets VARCHAR(40),
    IN p_serving_grams VARCHAR(6),
    IN p_serving_kcal VARCHAR(6),
    IN p_kcal_per_100g VARCHAR(5),
    IN p_note VARCHAR(255),
    IN p_sort_order VARCHAR(4)
)
SQL SECURITY INVOKER
BEGIN
    INSERT INTO health_planner.food_items (
        food_key, group_key, group_label, mode, name,
        unit, default_servings, presets, serving_grams, serving_kcal,
        kcal_per_100g, note, sort_order, created_at
    ) VALUES (
        p_food_key, p_group_key, p_group_label, p_mode, p_name,
        p_unit, p_default_servings, p_presets, p_serving_grams, p_serving_kcal,
        p_kcal_per_100g, p_note, p_sort_order, DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')
    )
    ON DUPLICATE KEY UPDATE
        group_key = VALUES(group_key),
        group_label = VALUES(group_label),
        mode = VALUES(mode),
        name = VALUES(name),
        unit = VALUES(unit),
        default_servings = VALUES(default_servings),
        presets = VALUES(presets),
        serving_grams = VALUES(serving_grams),
        serving_kcal = VALUES(serving_kcal),
        kcal_per_100g = VALUES(kcal_per_100g),
        note = VALUES(note),
        sort_order = VALUES(sort_order);
END//

CREATE PROCEDURE health_planner.sp_seed_food_items()
SQL SECURITY INVOKER
BEGIN
    -- Basic foods (USDA SR28, per 100g)
    CALL health_planner.sp_upsert_food_item('rice', 'basic', '기본 식품 (g 입력)', 'grams', '흰쌀밥', NULL, NULL, NULL, NULL, NULL, '130', NULL, '0010');
    CALL health_planner.sp_upsert_food_item('chicken', 'basic', '기본 식품 (g 입력)', 'grams', '구운 닭가슴살', NULL, NULL, NULL, NULL, NULL, '165', NULL, '0020');
    CALL health_planner.sp_upsert_food_item('egg', 'basic', '기본 식품 (g 입력)', 'grams', '삶은 달걀', NULL, NULL, NULL, NULL, NULL, '155', NULL, '0030');
    CALL health_planner.sp_upsert_food_item('banana', 'basic', '기본 식품 (g 입력)', 'grams', '바나나', NULL, NULL, NULL, NULL, NULL, '89', NULL, '0040');
    CALL health_planner.sp_upsert_food_item('apple', 'basic', '기본 식품 (g 입력)', 'grams', '사과 (껍질 포함)', NULL, NULL, NULL, NULL, NULL, '52', NULL, '0050');
    CALL health_planner.sp_upsert_food_item('sweet-potato', 'basic', '기본 식품 (g 입력)', 'grams', '구운 고구마', NULL, NULL, NULL, NULL, NULL, '90', NULL, '0060');
    CALL health_planner.sp_upsert_food_item('milk', 'basic', '기본 식품 (g 입력)', 'grams', '전지우유', NULL, NULL, NULL, NULL, NULL, '61', NULL, '0070');
    CALL health_planner.sp_upsert_food_item('broccoli', 'basic', '기본 식품 (g 입력)', 'grams', '삶은 브로콜리', NULL, NULL, NULL, NULL, NULL, '35', NULL, '0080');

    -- Chicken franchises
    CALL health_planner.sp_upsert_food_item('kyochon-honey-combo', 'chicken', '배달 치킨 (마리 단위)', 'serving', '교촌치킨 허니콤보', '마리', '0.5', '0.5,1', '880', '2816', '320', '교촌치킨 공식 100g당 320kcal · 1마리 원료육 880g 기준', '0110');
    CALL health_planner.sp_upsert_food_item('bbq-golden-olive', 'chicken', '배달 치킨 (마리 단위)', 'serving', 'BBQ 황금올리브치킨', '마리', '0.5', '0.5,1', '750', '1903', '253.7', 'BBQ 공식 100g당 253.7kcal · 1마리 완제품 약 750g 기준', '0120');
    CALL health_planner.sp_upsert_food_item('bhc-bburingkle', 'chicken', '배달 치킨 (마리 단위)', 'serving', 'BHC 뿌링클', '마리', '0.5', '0.5,1', '900', '3106', '345.1', '100g당 345.1kcal · 1마리 약 900g 기준', '0130');

    -- Domino's Pizza Korea official L (Original dough)
    CALL health_planner.sp_upsert_food_item('dominos-potato-l', 'pizza', '배달 피자 (도미노 L 오리지널 · 조각 단위)', 'serving', '도미노피자 포테이토 L', '조각', '2', '1,2,3,4', '150', '388.5', '259', '도미노피자 공식 오리지널 L 1조각(150g) · 388.5kcal 기준', '0210');
    CALL health_planner.sp_upsert_food_item('dominos-super-deluxe-l', 'pizza', '배달 피자 (도미노 L 오리지널 · 조각 단위)', 'serving', '도미노피자 슈퍼디럭스 L', '조각', '2', '1,2,3,4', '148.1', '349.4', '235.9', '도미노피자 공식 오리지널 L 1조각(148.1g) · 349.4kcal 기준', '0220');
    CALL health_planner.sp_upsert_food_item('dominos-pepperoni-l', 'pizza', '배달 피자 (도미노 L 오리지널 · 조각 단위)', 'serving', '도미노피자 페퍼로니 L', '조각', '2', '1,2,3,4', '114.4', '327.9', '286.6', '도미노피자 공식 오리지널 L 1조각(114.4g) · 327.9kcal 기준', '0230');

    -- Burgers & sides
    CALL health_planner.sp_upsert_food_item('mcd-bigmac', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '맥도날드 빅맥', '개', '1', '0.5,1,2', '228', '510', '223.7', '한국맥도날드 공식 단품 1개(228g) · 510kcal 기준', '0310');
    CALL health_planner.sp_upsert_food_item('mcd-shanghai', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '맥도날드 맥스파이시 상하이 버거', '개', '1', '0.5,1,2', '200', '445', '222.5', '한국맥도날드 공식 단품 1개(200g) · 445kcal 기준', '0320');
    CALL health_planner.sp_upsert_food_item('mcd-fries-m', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '맥도날드 후렌치 후라이 M', '개', '1', '0.5,1,2', '114', '324', '284.2', '한국맥도날드 공식 미디엄 1개(114g) · 324kcal 기준', '0330');
    CALL health_planner.sp_upsert_food_item('bk-whopper', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '버거킹 와퍼', '개', '1', '0.5,1,2', '278', '619', '222.7', '버거킹 단품 1개(278g) · 619kcal 기준', '0340');
    CALL health_planner.sp_upsert_food_item('bk-whopper-jr', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '버거킹 와퍼주니어', '개', '1', '0.5,1,2', '158', '376', '238', '버거킹 공식 단품 1개(158g) · 376kcal 기준', '0350');
    CALL health_planner.sp_upsert_food_item('momstouch-thigh', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '맘스터치 싸이버거', '개', '1', '0.5,1,2', '230', '594', '258.3', '맘스터치 단품 1개(230g) · 594kcal 기준', '0360');
    CALL health_planner.sp_upsert_food_item('lotteria-bulgogi', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '롯데리아 리아 불고기', '개', '1', '0.5,1,2', '192', '462', '240.6', '롯데리아 단품 1개(192g) · 462kcal 기준', '0370');
    CALL health_planner.sp_upsert_food_item('lotteria-shrimp', 'burger', '배달 버거·사이드 (개 단위)', 'serving', '롯데리아 리아 새우', '개', '1', '0.5,1,2', '179', '473', '264.2', '롯데리아 단품 1개(179g) · 473kcal 기준', '0380');

    -- Sandwiches & cafe
    CALL health_planner.sp_upsert_food_item('subway-egg-mayo', 'cafe', '배달 샌드위치·카페 (개·잔 단위)', 'serving', '써브웨이 에그마요 15cm', '개', '1', '0.5,1,2', '220', '416', '189.1', '써브웨이 공식 15cm 기본(치즈·소스 제외, 약 220g) · 416kcal 기준', '0410');
    CALL health_planner.sp_upsert_food_item('subway-roast-chicken', 'cafe', '배달 샌드위치·카페 (개·잔 단위)', 'serving', '써브웨이 로스트 치킨 15cm', '개', '1', '0.5,1,2', '224', '300', '133.9', '써브웨이 공식 15cm 기본(치즈·소스 제외, 약 224g) · 300kcal 기준', '0420');
    CALL health_planner.sp_upsert_food_item('subway-italian-bmt', 'cafe', '배달 샌드위치·카페 (개·잔 단위)', 'serving', '써브웨이 이탈리안 비엠티 15cm', '개', '1', '0.5,1,2', '222', '388', '174.8', '써브웨이 공식 15cm 기본(치즈·소스 제외, 약 222g) · 388kcal 기준', '0430');
    CALL health_planner.sp_upsert_food_item('starbucks-iced-americano', 'cafe', '배달 샌드위치·카페 (개·잔 단위)', 'serving', '스타벅스 아이스 아메리카노 Tall', '잔', '1', '1,2', '355', '10', '2.8', '스타벅스 코리아 공식 Tall(355ml) · 10kcal 기준', '0440');
    CALL health_planner.sp_upsert_food_item('starbucks-iced-latte', 'cafe', '배달 샌드위치·카페 (개·잔 단위)', 'serving', '스타벅스 아이스 카페 라떼 Tall', '잔', '1', '1,2', '355', '120', '33.8', '스타벅스 코리아 공식 Tall(355ml, 일반 우유) · 120kcal 기준', '0450');
END//

DELIMITER ;

CALL health_planner.sp_seed_food_items();
