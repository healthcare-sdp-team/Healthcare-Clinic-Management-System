-- Forward-only Consultation-Type Configuration SQL for healthcare-development (xkpikqcytpfjezzgaxgf)
-- Hardened atomic transaction with locking, canonical precondition checks, conflict guards, and exact-set postconditions.
-- NOTE: Hosted activation requires explicit Product/Owner authorization AND CLINIC_PATIENT_CONSULTATION_TYPES_ENABLED=1.

BEGIN;

LOCK TABLE public.consultation_types, public.doctor_consultation_type_eligibility IN SHARE ROW EXCLUSIVE MODE;

DO $$
DECLARE
    v_valid_offerings integer;
    v_conflict_count integer;
    v_pre_unrelated integer;
    v_post_unrelated integer;
    v_catalog_ok integer;
    v_matched_mappings integer;
    v_missing_mappings integer;
    v_bad_target_mappings integer;
BEGIN
    -- 1. Lock and verify all 6 approved Doctor-clinic-service offerings using canonical directory & active rules.
    --    Excludes non-public/test doctor accounts (e.g. RC-TEST Doctor Two, is_public = false).
    PERFORM 1
    FROM public.doctor_clinic_assignments dca
    JOIN public.doctor_profiles dp ON dp.id = dca.doctor_id
    JOIN public.user_accounts ua ON ua.id = dp.account_id
    JOIN public.clinic_services cs ON cs.id = dca.clinic_service_id
    JOIN public.clinics c ON c.id = cs.clinic_id
    JOIN public.healthcare_services hs ON hs.id = cs.service_id
    WHERE (dca.doctor_id, dca.clinic_service_id) IN (
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'b72a1099-576c-4f43-86a3-4c6694fcb0a7'::uuid),
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'a159828b-5601-4103-8439-3f14f9b8ab48'::uuid),
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, '5d1c4a2c-f4ea-4fbe-ac63-407dd4a8ac66'::uuid),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'd58be44a-2710-4b02-b5c1-2d13e60c6e95'::uuid),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'e2f0d262-a3ec-4452-9938-453643966a04'::uuid),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'a931b22a-9805-47cc-b698-392686cbc195'::uuid)
    )
    FOR SHARE OF dca, dp, ua, cs, c, hs;

    WITH approved(doctor_id, clinic_service_id, clinic_name, service_name) AS (
        VALUES
            ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'b72a1099-576c-4f43-86a3-4c6694fcb0a7'::uuid, 'Batticaloa Medical Centre', 'General Medicine'),
            ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'a159828b-5601-4103-8439-3f14f9b8ab48'::uuid, 'Batticaloa Medical Centre', 'Internal Medicine'),
            ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, '5d1c4a2c-f4ea-4fbe-ac63-407dd4a8ac66'::uuid, 'Kalmunai Healthcare Centre', 'General Medicine'),
            ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'd58be44a-2710-4b02-b5c1-2d13e60c6e95'::uuid, 'Batticaloa Medical Centre', 'Paediatrics'),
            ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'e2f0d262-a3ec-4452-9938-453643966a04'::uuid, 'Eastern Family Clinic', 'Paediatrics'),
            ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'a931b22a-9805-47cc-b698-392686cbc195'::uuid, 'Kalmunai Healthcare Centre', 'Child Healthcare')
    )
    SELECT count(DISTINCT (a.doctor_id, a.clinic_service_id))
    INTO v_valid_offerings
    FROM approved a
    JOIN public.doctor_clinic_assignments dca
      ON dca.doctor_id = a.doctor_id
     AND dca.clinic_service_id = a.clinic_service_id
     AND dca.status = 'active'
    JOIN public.doctor_profiles dp
      ON dp.id = a.doctor_id
     AND dp.is_public = true
    JOIN public.user_accounts ua
      ON ua.id = dp.account_id
     AND ua.role = 'doctor'
     AND ua.status = 'active'
     AND NOT ua.must_change_password
    JOIN public.clinic_services cs
      ON cs.id = a.clinic_service_id
     AND cs.status = 'active'
    JOIN public.clinics c
      ON c.id = cs.clinic_id
     AND c.status = 'active'
     AND c.name = a.clinic_name
    JOIN public.healthcare_services hs
      ON hs.id = cs.service_id
     AND hs.status = 'active'
     AND hs.name = a.service_name;

    IF v_valid_offerings <> 6 THEN
        RAISE EXCEPTION 'Precondition failed: expected 6 active valid approved offerings, found %', v_valid_offerings;
    END IF;

    -- 2. Abort if existing catalog rows conflict with approved code/name/active values (never overwrite silently).
    SELECT count(*)
    INTO v_conflict_count
    FROM public.consultation_types ct
    WHERE (ct.code = 'initial' AND (ct.name IS DISTINCT FROM 'Initial consultation' OR ct.active IS DISTINCT FROM true))
       OR (ct.code = 'follow_up' AND (ct.name IS DISTINCT FROM 'Follow-up consultation' OR ct.active IS DISTINCT FROM true))
       OR (ct.name = 'Initial consultation' AND ct.code IS DISTINCT FROM 'initial')
       OR (ct.name = 'Follow-up consultation' AND ct.code IS DISTINCT FROM 'follow_up');

    IF v_conflict_count > 0 THEN
        RAISE EXCEPTION 'Precondition failed: conflicting consultation_types catalog entry exists (count=%)', v_conflict_count;
    END IF;

    -- Snapshot unrelated eligibility rows before writes.
    SELECT count(*)
    INTO v_pre_unrelated
    FROM public.doctor_consultation_type_eligibility e
    LEFT JOIN public.consultation_types ct ON ct.id = e.consultation_type_id
    WHERE (e.doctor_id, e.clinic_service_id, coalesce(ct.code, '')) NOT IN (
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'b72a1099-576c-4f43-86a3-4c6694fcb0a7'::uuid, 'initial'),
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'b72a1099-576c-4f43-86a3-4c6694fcb0a7'::uuid, 'follow_up'),
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'a159828b-5601-4103-8439-3f14f9b8ab48'::uuid, 'initial'),
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'a159828b-5601-4103-8439-3f14f9b8ab48'::uuid, 'follow_up'),
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, '5d1c4a2c-f4ea-4fbe-ac63-407dd4a8ac66'::uuid, 'initial'),
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, '5d1c4a2c-f4ea-4fbe-ac63-407dd4a8ac66'::uuid, 'follow_up'),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'd58be44a-2710-4b02-b5c1-2d13e60c6e95'::uuid, 'initial'),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'd58be44a-2710-4b02-b5c1-2d13e60c6e95'::uuid, 'follow_up'),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'e2f0d262-a3ec-4452-9938-453643966a04'::uuid, 'initial'),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'e2f0d262-a3ec-4452-9938-453643966a04'::uuid, 'follow_up'),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'a931b22a-9805-47cc-b698-392686cbc195'::uuid, 'initial'),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'a931b22a-9805-47cc-b698-392686cbc195'::uuid, 'follow_up')
    );

    -- 3. Insert approved catalog entries (reusing matching canonical records).
    INSERT INTO public.consultation_types (code, name, active)
    VALUES
        ('initial', 'Initial consultation', true),
        ('follow_up', 'Follow-up consultation', true)
    ON CONFLICT (code) DO NOTHING;

    -- 4. Insert exactly the 12 approved eligibility mappings.
    WITH selected_types AS (
        SELECT id, code FROM public.consultation_types WHERE code IN ('initial', 'follow_up') AND active = true
    ),
    approved_offerings(doctor_id, clinic_service_id) AS (
        VALUES
            ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'b72a1099-576c-4f43-86a3-4c6694fcb0a7'::uuid),
            ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'a159828b-5601-4103-8439-3f14f9b8ab48'::uuid),
            ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, '5d1c4a2c-f4ea-4fbe-ac63-407dd4a8ac66'::uuid),
            ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'd58be44a-2710-4b02-b5c1-2d13e60c6e95'::uuid),
            ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'e2f0d262-a3ec-4452-9938-453643966a04'::uuid),
            ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'a931b22a-9805-47cc-b698-392686cbc195'::uuid)
    )
    INSERT INTO public.doctor_consultation_type_eligibility (doctor_id, clinic_service_id, consultation_type_id)
    SELECT ao.doctor_id, ao.clinic_service_id, st.id
    FROM approved_offerings ao
    CROSS JOIN selected_types st
    ON CONFLICT (doctor_id, clinic_service_id, consultation_type_id) DO NOTHING;

    -- 5. Mandatory postconditions: exact catalog, exact 6 offerings, exact 12-mapping set equality, zero side effects.
    SELECT count(*)
    INTO v_catalog_ok
    FROM public.consultation_types
    WHERE (code = 'initial' AND name = 'Initial consultation' AND active = true)
       OR (code = 'follow_up' AND name = 'Follow-up consultation' AND active = true);

    IF v_catalog_ok <> 2 THEN
        RAISE EXCEPTION 'Postcondition failed: expected 2 active approved catalog entries, found %', v_catalog_ok;
    END IF;

    WITH expected_pairs(doctor_id, clinic_service_id, code) AS (
        SELECT ao.doctor_id, ao.clinic_service_id, c.code
        FROM (VALUES
            ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'b72a1099-576c-4f43-86a3-4c6694fcb0a7'::uuid),
            ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'a159828b-5601-4103-8439-3f14f9b8ab48'::uuid),
            ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, '5d1c4a2c-f4ea-4fbe-ac63-407dd4a8ac66'::uuid),
            ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'd58be44a-2710-4b02-b5c1-2d13e60c6e95'::uuid),
            ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'e2f0d262-a3ec-4452-9938-453643966a04'::uuid),
            ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'a931b22a-9805-47cc-b698-392686cbc195'::uuid)
        ) AS ao(doctor_id, clinic_service_id)
        CROSS JOIN (VALUES ('initial'), ('follow_up')) AS c(code)
    ),
    expected_ids AS (
        SELECT ep.doctor_id, ep.clinic_service_id, ct.id AS consultation_type_id
        FROM expected_pairs ep
        JOIN public.consultation_types ct ON ct.code = ep.code
    ),
    actual_target AS (
        SELECT e.doctor_id, e.clinic_service_id, e.consultation_type_id
        FROM public.doctor_consultation_type_eligibility e
        WHERE (e.doctor_id, e.clinic_service_id, e.consultation_type_id) IN (
            SELECT doctor_id, clinic_service_id, consultation_type_id FROM expected_ids
        )
    )
    SELECT
        (SELECT count(*) FROM actual_target),
        (SELECT count(*) FROM (SELECT * FROM expected_ids EXCEPT SELECT * FROM actual_target) AS m),
        (SELECT count(*) FROM actual_target at
         JOIN public.doctor_profiles dp ON dp.id = at.doctor_id
         JOIN public.user_accounts ua ON ua.id = dp.account_id
         WHERE dp.is_public IS DISTINCT FROM true OR ua.status IS DISTINCT FROM 'active')
    INTO v_matched_mappings, v_missing_mappings, v_bad_target_mappings;

    IF v_matched_mappings <> 12 OR v_missing_mappings <> 0 OR v_bad_target_mappings <> 0 THEN
        RAISE EXCEPTION 'Postcondition failed: matched=%, missing=%, bad_target=%', v_matched_mappings, v_missing_mappings, v_bad_target_mappings;
    END IF;

    SELECT count(*)
    INTO v_post_unrelated
    FROM public.doctor_consultation_type_eligibility e
    LEFT JOIN public.consultation_types ct ON ct.id = e.consultation_type_id
    WHERE (e.doctor_id, e.clinic_service_id, coalesce(ct.code, '')) NOT IN (
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'b72a1099-576c-4f43-86a3-4c6694fcb0a7'::uuid, 'initial'),
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'b72a1099-576c-4f43-86a3-4c6694fcb0a7'::uuid, 'follow_up'),
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'a159828b-5601-4103-8439-3f14f9b8ab48'::uuid, 'initial'),
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, 'a159828b-5601-4103-8439-3f14f9b8ab48'::uuid, 'follow_up'),
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, '5d1c4a2c-f4ea-4fbe-ac63-407dd4a8ac66'::uuid, 'initial'),
        ('811184d6-a6d6-4a2a-a2f5-6b9b1356fe40'::uuid, '5d1c4a2c-f4ea-4fbe-ac63-407dd4a8ac66'::uuid, 'follow_up'),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'd58be44a-2710-4b02-b5c1-2d13e60c6e95'::uuid, 'initial'),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'd58be44a-2710-4b02-b5c1-2d13e60c6e95'::uuid, 'follow_up'),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'e2f0d262-a3ec-4452-9938-453643966a04'::uuid, 'initial'),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'e2f0d262-a3ec-4452-9938-453643966a04'::uuid, 'follow_up'),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'a931b22a-9805-47cc-b698-392686cbc195'::uuid, 'initial'),
        ('8f7de9b7-11ce-44a1-ae67-f57ca27ea742'::uuid, 'a931b22a-9805-47cc-b698-392686cbc195'::uuid, 'follow_up')
    );

    IF v_post_unrelated <> v_pre_unrelated THEN
        RAISE EXCEPTION 'Postcondition failed: unrelated eligibility mappings changed (pre=%, post=%)', v_pre_unrelated, v_post_unrelated;
    END IF;
END $$;

COMMIT;
