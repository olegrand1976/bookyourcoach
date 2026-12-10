-- Schéma de base PostgreSQL de BookYourCoach, généré par scripts/postgresql/generer-schema.sh
-- depuis 230cc5a4cecd (2026-12-09). Ne pas modifier à la main : régénérer.
--
-- PostgreSQL database dump
--


-- Dumped from database version 15.20 (Debian 15.20-1.pgdg13+1)
-- Dumped by pg_dump version 15.20 (Debian 15.20-1.pgdg13+1)

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: public; Type: SCHEMA; Schema: -; Owner: -
--

-- *not* creating schema, since initdb creates it


SET default_tablespace = '';


--
-- Name: activity_types; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.activity_types (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    description text,
    icon character varying(255),
    color character varying(255) DEFAULT '#6B7280'::character varying NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: activity_types_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.activity_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: activity_types_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.activity_types_id_seq OWNED BY public.activity_types.id;


--
-- Name: app_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.app_settings (
    id bigint NOT NULL,
    app_name character varying(255) DEFAULT 'activibe'::character varying NOT NULL,
    primary_color character varying(255) DEFAULT '#2563eb'::character varying NOT NULL,
    secondary_color character varying(255) DEFAULT '#1e40af'::character varying NOT NULL,
    accent_color character varying(255) DEFAULT '#3b82f6'::character varying NOT NULL,
    logo_url character varying(255),
    logo_path character varying(255),
    app_description text,
    contact_email character varying(255),
    contact_phone character varying(255),
    social_links jsonb,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    key character varying(255),
    value text,
    type character varying(255) DEFAULT 'string'::character varying NOT NULL,
    "group" character varying(255)
);


--
-- Name: app_settings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.app_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: app_settings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.app_settings_id_seq OWNED BY public.app_settings.id;


--
-- Name: audit_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.audit_logs (
    id bigint NOT NULL,
    user_id bigint,
    action character varying(255) NOT NULL,
    model_type character varying(255),
    model_id bigint,
    data jsonb,
    ip_address character varying(255),
    user_agent text,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: audit_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.audit_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: audit_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.audit_logs_id_seq OWNED BY public.audit_logs.id;


--
-- Name: availabilities; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.availabilities (
    id bigint NOT NULL,
    teacher_id bigint NOT NULL,
    location_id bigint NOT NULL,
    start_time timestamp without time zone NOT NULL,
    end_time timestamp without time zone NOT NULL,
    is_available boolean DEFAULT true NOT NULL,
    notes text,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: availabilities_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.availabilities_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: availabilities_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.availabilities_id_seq OWNED BY public.availabilities.id;


--
-- Name: bookings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.bookings (
    id bigint NOT NULL,
    student_id bigint NOT NULL,
    lesson_id bigint NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    booked_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    confirmed_at timestamp without time zone,
    cancelled_at timestamp without time zone,
    notes text,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT bookings_status_check CHECK (((status)::text = ANY (ARRAY['pending'::text, 'confirmed'::text, 'cancelled'::text, 'completed'::text])))
);


--
-- Name: bookings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.bookings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: bookings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.bookings_id_seq OWNED BY public.bookings.id;


--
-- Name: cache; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration integer NOT NULL
);


--
-- Name: cache_locks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration integer NOT NULL
);


--
-- Name: cash_registers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cash_registers (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    location character varying(255),
    is_active boolean DEFAULT true NOT NULL,
    current_balance numeric(10,2) DEFAULT 0.00 NOT NULL,
    last_closing_at timestamp without time zone,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: cash_registers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.cash_registers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: cash_registers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.cash_registers_id_seq OWNED BY public.cash_registers.id;


--
-- Name: certifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.certifications (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    issuing_authority character varying(255) NOT NULL,
    category character varying(255) NOT NULL,
    activity_type_id bigint,
    validity_years integer,
    requirements jsonb,
    description text,
    icon character varying(255),
    is_active boolean DEFAULT true NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT certifications_category_check CHECK (((category)::text = ANY (ARRAY['official'::text, 'federation'::text, 'continuing_education'::text, 'specialized'::text])))
);


--
-- Name: certifications_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.certifications_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: certifications_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.certifications_id_seq OWNED BY public.certifications.id;


--
-- Name: club_activity_types; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_activity_types (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    activity_type_id bigint NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: club_activity_types_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_activity_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_activity_types_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_activity_types_id_seq OWNED BY public.club_activity_types.id;


--
-- Name: club_closure_days; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_closure_days (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    closed_on date NOT NULL,
    closed_by_user_id bigint,
    detached_links jsonb,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: club_closure_days_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_closure_days_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_closure_days_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_closure_days_id_seq OWNED BY public.club_closure_days.id;


--
-- Name: club_closure_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_closure_requests (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    user_id bigint,
    closed_on date NOT NULL,
    action character varying(10) NOT NULL,
    confirmation_method character varying(20),
    outcome character varying(30) NOT NULL,
    impacted_lessons bigint,
    ip_address character varying(45),
    forwarded_for character varying(500),
    user_agent text,
    device_type character varying(20),
    browser character varying(50),
    platform character varying(50),
    country_code character varying(2),
    country character varying(100),
    region character varying(100),
    city character varying(100),
    time_zone character varying(64),
    organisation character varying(150),
    accuracy_radius_km integer,
    created_at timestamp without time zone
);


--
-- Name: club_closure_requests_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_closure_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_closure_requests_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_closure_requests_id_seq OWNED BY public.club_closure_requests.id;


--
-- Name: club_communication_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_communication_logs (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    sent_by_user_id bigint NOT NULL,
    audience character varying(20) NOT NULL,
    selection_mode character varying(20) DEFAULT 'all'::character varying NOT NULL,
    selected_teacher_ids jsonb,
    selected_student_ids jsonb,
    subject character varying(255) NOT NULL,
    body text NOT NULL,
    recipient_count bigint DEFAULT '0'::bigint NOT NULL,
    sent_count bigint DEFAULT '0'::bigint NOT NULL,
    failed_count bigint DEFAULT '0'::bigint NOT NULL,
    teacher_recipient_count bigint,
    student_recipient_count bigint,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: club_communication_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_communication_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_communication_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_communication_logs_id_seq OWNED BY public.club_communication_logs.id;


--
-- Name: club_custom_specialties; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_custom_specialties (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    activity_type_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    description text,
    duration_minutes integer DEFAULT 60 NOT NULL,
    base_price numeric(8,2) DEFAULT 0.00 NOT NULL,
    skill_levels jsonb,
    min_participants integer DEFAULT 1 NOT NULL,
    max_participants integer DEFAULT 8 NOT NULL,
    equipment_required jsonb,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: club_custom_specialties_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_custom_specialties_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_custom_specialties_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_custom_specialties_id_seq OWNED BY public.club_custom_specialties.id;


--
-- Name: club_disciplines; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_disciplines (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    discipline_id bigint NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: club_disciplines_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_disciplines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_disciplines_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_disciplines_id_seq OWNED BY public.club_disciplines.id;


--
-- Name: club_facilities; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_facilities (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    type character varying(255) DEFAULT 'manège'::character varying NOT NULL,
    description text,
    capacity integer DEFAULT 1 NOT NULL,
    equipment jsonb,
    is_indoor boolean DEFAULT true NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: club_facilities_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_facilities_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_facilities_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_facilities_id_seq OWNED BY public.club_facilities.id;


--
-- Name: club_managers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_managers (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    user_id bigint NOT NULL,
    role character varying(255) DEFAULT 'manager'::character varying NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT club_managers_role_check CHECK (((role)::text = ANY (ARRAY['owner'::text, 'manager'::text, 'admin'::text])))
);


--
-- Name: club_managers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_managers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_managers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_managers_id_seq OWNED BY public.club_managers.id;


--
-- Name: club_open_slot_course_types; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_open_slot_course_types (
    id bigint NOT NULL,
    club_open_slot_id bigint NOT NULL,
    course_type_id bigint NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: club_open_slot_course_types_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_open_slot_course_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_open_slot_course_types_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_open_slot_course_types_id_seq OWNED BY public.club_open_slot_course_types.id;


--
-- Name: club_open_slots; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_open_slots (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    day_of_week smallint NOT NULL,
    start_time time without time zone NOT NULL,
    end_time time without time zone NOT NULL,
    discipline_id bigint,
    max_capacity integer DEFAULT 1 NOT NULL,
    max_slots integer DEFAULT 1 NOT NULL,
    duration integer DEFAULT 60 NOT NULL,
    price numeric(8,2) DEFAULT 0.00 NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: club_open_slots_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_open_slots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_open_slots_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_open_slots_id_seq OWNED BY public.club_open_slots.id;


--
-- Name: club_payroll_snapshots; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_payroll_snapshots (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    year integer NOT NULL,
    month smallint NOT NULL,
    is_current boolean,
    calculation_version character varying(32) NOT NULL,
    teachers_count bigint DEFAULT '0'::bigint NOT NULL,
    total_commissions_dcl numeric(12,2) DEFAULT 0.00 NOT NULL,
    total_commissions_ndcl numeric(12,2) DEFAULT 0.00 NOT NULL,
    total_a_payer numeric(12,2) DEFAULT 0.00 NOT NULL,
    statistics jsonb NOT NULL,
    payload jsonb NOT NULL,
    validated_by_user_id bigint,
    validated_by_name character varying(255),
    validated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    validation_confirmation_method character varying(20) NOT NULL,
    revoked_by_user_id bigint,
    revoked_by_name character varying(255),
    revoked_at timestamp without time zone,
    revocation_reason text,
    revocation_confirmation_method character varying(20),
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: club_payroll_snapshots_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_payroll_snapshots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_payroll_snapshots_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_payroll_snapshots_id_seq OWNED BY public.club_payroll_snapshots.id;


--
-- Name: club_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_settings (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    feature_key character varying(255) NOT NULL,
    feature_name character varying(255) NOT NULL,
    feature_category character varying(255) NOT NULL,
    is_enabled boolean DEFAULT false NOT NULL,
    configuration jsonb,
    description text,
    icon character varying(255),
    sort_order integer DEFAULT 0 NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: club_settings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_settings_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_settings_id_seq OWNED BY public.club_settings.id;


--
-- Name: club_students; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_students (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    student_id bigint NOT NULL,
    level character varying(255),
    goals text,
    medical_info text,
    preferred_disciplines jsonb,
    is_active boolean DEFAULT true NOT NULL,
    is_blocked boolean DEFAULT true NOT NULL,
    subscription_creation_blocked boolean DEFAULT true NOT NULL,
    joined_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: club_students_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_students_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_students_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_students_id_seq OWNED BY public.club_students.id;


--
-- Name: club_teachers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_teachers (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    teacher_id bigint NOT NULL,
    allowed_disciplines jsonb,
    restricted_disciplines jsonb,
    hourly_rate numeric(8,2),
    contract_type character varying(255) DEFAULT 'freelance'::character varying NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    joined_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: club_teachers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_teachers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_teachers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_teachers_id_seq OWNED BY public.club_teachers.id;


--
-- Name: club_user; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.club_user (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    user_id bigint NOT NULL,
    role character varying(255) DEFAULT 'member'::character varying NOT NULL,
    is_admin boolean DEFAULT false NOT NULL,
    joined_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT club_user_role_check CHECK (((role)::text = ANY (ARRAY['owner'::text, 'manager'::text, 'member'::text, 'teacher'::text, 'student'::text, 'admin'::text])))
);


--
-- Name: club_user_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.club_user_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: club_user_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.club_user_id_seq OWNED BY public.club_user.id;


--
-- Name: clubs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.clubs (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    company_number character varying(255),
    legal_representative_name character varying(255),
    legal_representative_role character varying(255),
    insurance_rc_company character varying(255),
    insurance_rc_policy_number character varying(255),
    insurance_additional_company character varying(255),
    insurance_additional_policy_number character varying(255),
    insurance_additional_details text,
    expense_reimbursement_type character varying(255) DEFAULT 'aucun'::character varying NOT NULL,
    expense_reimbursement_details text,
    description text,
    email character varying(255) NOT NULL,
    phone character varying(255),
    street character varying(255),
    street_number character varying(255),
    street_box character varying(255),
    qr_code character varying(255),
    qr_code_generated_at timestamp without time zone,
    address text,
    city character varying(255),
    postal_code character varying(255),
    country character varying(255) DEFAULT 'France'::character varying NOT NULL,
    website character varying(255),
    facilities jsonb,
    disciplines jsonb,
    activity_types jsonb,
    discipline_settings jsonb,
    schedule_config jsonb,
    max_students integer,
    subscription_price numeric(8,2),
    default_subscription_total_lessons integer DEFAULT 10,
    default_subscription_free_lessons integer DEFAULT 1,
    default_subscription_price numeric(8,2) DEFAULT 180.00,
    default_subscription_validity_value integer DEFAULT 12,
    default_subscription_validity_unit character varying(255) DEFAULT 'weeks'::character varying,
    is_active boolean DEFAULT true NOT NULL,
    terms_and_conditions text,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    activity_type_id bigint,
    seasonal_variation numeric(5,2) DEFAULT 0.00 NOT NULL,
    weather_dependency boolean DEFAULT false NOT NULL,
    default_cancellation_deadline_hours smallint,
    CONSTRAINT clubs_default_subscription_validity_unit_check CHECK (((default_subscription_validity_unit)::text = ANY (ARRAY['weeks'::text, 'months'::text]))),
    CONSTRAINT clubs_expense_reimbursement_type_check CHECK (((expense_reimbursement_type)::text = ANY (ARRAY['forfait'::text, 'reel'::text, 'aucun'::text])))
);


--
-- Name: clubs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.clubs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: clubs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.clubs_id_seq OWNED BY public.clubs.id;


--
-- Name: course_assignments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.course_assignments (
    id bigint NOT NULL,
    course_slot_id bigint NOT NULL,
    teacher_id bigint NOT NULL,
    contract_id bigint,
    assignment_date date NOT NULL,
    status character varying(255) DEFAULT 'assigned'::character varying NOT NULL,
    hourly_rate numeric(8,2) NOT NULL,
    actual_duration integer,
    notes text,
    confirmed_at timestamp without time zone,
    completed_at timestamp without time zone,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT course_assignments_status_check CHECK (((status)::text = ANY (ARRAY['assigned'::text, 'confirmed'::text, 'completed'::text, 'cancelled'::text, 'no_show'::text])))
);


--
-- Name: course_assignments_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.course_assignments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: course_assignments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.course_assignments_id_seq OWNED BY public.course_assignments.id;


--
-- Name: course_slots; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.course_slots (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    facility_id bigint NOT NULL,
    course_type_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    start_time time without time zone NOT NULL,
    end_time time without time zone NOT NULL,
    day_of_week character varying(255) NOT NULL,
    start_date date NOT NULL,
    end_date date,
    max_students integer DEFAULT 8 NOT NULL,
    price numeric(8,2) NOT NULL,
    is_recurring boolean DEFAULT true NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    notes text,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT course_slots_day_of_week_check CHECK (((day_of_week)::text = ANY (ARRAY['monday'::text, 'tuesday'::text, 'wednesday'::text, 'thursday'::text, 'friday'::text, 'saturday'::text, 'sunday'::text])))
);


--
-- Name: course_slots_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.course_slots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: course_slots_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.course_slots_id_seq OWNED BY public.course_slots.id;


--
-- Name: course_types; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.course_types (
    id bigint NOT NULL,
    club_id bigint,
    name character varying(255) NOT NULL,
    description text,
    duration integer,
    duration_minutes integer,
    is_individual boolean DEFAULT false NOT NULL,
    max_participants integer,
    is_active boolean DEFAULT true NOT NULL,
    price numeric(8,2),
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    discipline_id bigint
);


--
-- Name: course_types_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.course_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: course_types_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.course_types_id_seq OWNED BY public.course_types.id;


--
-- Name: disciplines; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.disciplines (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    description text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    activity_type_id bigint,
    slug character varying(255),
    min_participants integer DEFAULT 1 NOT NULL,
    max_participants integer DEFAULT 8 NOT NULL,
    duration_minutes integer DEFAULT 60 NOT NULL,
    equipment_required jsonb,
    skill_levels jsonb,
    base_price numeric(8,2)
);


--
-- Name: disciplines_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.disciplines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: disciplines_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.disciplines_id_seq OWNED BY public.disciplines.id;


--
-- Name: facilities; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.facilities (
    id bigint NOT NULL,
    activity_type_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    type character varying(255) DEFAULT 'indoor'::character varying NOT NULL,
    capacity integer DEFAULT 1 NOT NULL,
    dimensions jsonb,
    equipment jsonb,
    description text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: facilities_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.facilities_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: facilities_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.facilities_id_seq OWNED BY public.facilities.id;


--
-- Name: failed_jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection text NOT NULL,
    queue text NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;


--
-- Name: google_calendar_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.google_calendar_tokens (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    access_token text NOT NULL,
    user_info text NOT NULL,
    calendars text NOT NULL,
    expires_at timestamp without time zone,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: google_calendar_tokens_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.google_calendar_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: google_calendar_tokens_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.google_calendar_tokens_id_seq OWNED BY public.google_calendar_tokens.id;


--
-- Name: invoices; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.invoices (
    id bigint NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: invoices_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.invoices_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: invoices_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.invoices_id_seq OWNED BY public.invoices.id;


--
-- Name: job_batches; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);


--
-- Name: jobs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at bigint,
    available_at bigint NOT NULL,
    created_at bigint NOT NULL
);


--
-- Name: jobs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: jobs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id;


--
-- Name: lesson_action_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.lesson_action_logs (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    lesson_id bigint,
    student_id bigint,
    subscription_instance_id bigint,
    teacher_id bigint,
    old_teacher_id bigint,
    performed_by_user_id bigint,
    performed_by_role character varying(32),
    action character varying(64) NOT NULL,
    meta jsonb,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: lesson_action_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.lesson_action_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: lesson_action_logs_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.lesson_action_logs_id_seq OWNED BY public.lesson_action_logs.id;


--
-- Name: lesson_movement_histories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.lesson_movement_histories (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    lesson_id bigint,
    event character varying(64) NOT NULL,
    update_scope character varying(32),
    cascade_from_lesson_id bigint,
    old_teacher_id bigint,
    new_teacher_id bigint,
    old_start_time timestamp without time zone,
    new_start_time timestamp without time zone,
    old_end_time timestamp without time zone,
    new_end_time timestamp without time zone,
    old_status character varying(32),
    new_status character varying(32),
    student_id bigint,
    performed_by_user_id bigint,
    performed_by_role character varying(32),
    meta jsonb,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: lesson_movement_histories_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.lesson_movement_histories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: lesson_movement_histories_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.lesson_movement_histories_id_seq OWNED BY public.lesson_movement_histories.id;


--
-- Name: lesson_recurring_slots; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.lesson_recurring_slots (
    id bigint NOT NULL,
    lesson_id bigint NOT NULL,
    recurring_slot_id bigint NOT NULL,
    subscription_instance_id bigint NOT NULL,
    generated_at timestamp without time zone,
    generated_by character varying(255) DEFAULT 'auto'::character varying NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT lesson_recurring_slots_generated_by_check CHECK (((generated_by)::text = ANY (ARRAY['auto'::text, 'manual'::text])))
);


--
-- Name: lesson_recurring_slots_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.lesson_recurring_slots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: lesson_recurring_slots_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.lesson_recurring_slots_id_seq OWNED BY public.lesson_recurring_slots.id;


--
-- Name: lesson_replacements; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.lesson_replacements (
    id bigint NOT NULL,
    lesson_id bigint NOT NULL,
    original_teacher_id bigint NOT NULL,
    replacement_teacher_id bigint NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    reason character varying(255) NOT NULL,
    notes text,
    requested_at timestamp without time zone,
    responded_at timestamp without time zone,
    reminder_48h_sent_at timestamp without time zone,
    reminder_24h_sent_at timestamp without time zone,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    validation_reminders_count smallint DEFAULT '0'::smallint NOT NULL,
    last_validation_reminder_at timestamp without time zone,
    CONSTRAINT lesson_replacements_status_check CHECK (((status)::text = ANY (ARRAY['pending'::text, 'accepted'::text, 'rejected'::text, 'cancelled'::text])))
);


--
-- Name: lesson_replacements_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.lesson_replacements_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: lesson_replacements_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.lesson_replacements_id_seq OWNED BY public.lesson_replacements.id;


--
-- Name: lesson_student; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.lesson_student (
    id bigint NOT NULL,
    lesson_id bigint NOT NULL,
    student_id bigint NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    price numeric(8,2),
    notes text,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT lesson_student_status_check CHECK (((status)::text = ANY (ARRAY['confirmed'::text, 'pending'::text, 'cancelled'::text])))
);


--
-- Name: lesson_student_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.lesson_student_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: lesson_student_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.lesson_student_id_seq OWNED BY public.lesson_student.id;


--
-- Name: lessons; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.lessons (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    teacher_id bigint NOT NULL,
    student_id bigint,
    course_type_id bigint NOT NULL,
    location_id bigint NOT NULL,
    start_time timestamp without time zone NOT NULL,
    end_time timestamp without time zone NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying,
    cancelled_at timestamp without time zone,
    cancelled_by_user_id bigint,
    cancelled_by_role character varying(32),
    cancelled_subscription_instance_ids jsonb,
    est_legacy boolean DEFAULT false NOT NULL,
    deduct_from_subscription boolean DEFAULT true NOT NULL,
    recurrence_skipped_reason character varying(500),
    date_paiement date,
    montant numeric(10,2),
    price numeric(8,2) NOT NULL,
    notes text,
    cancellation_reason character varying(50),
    cancellation_certificate_path character varying(255),
    cancellation_count_in_subscription boolean DEFAULT false NOT NULL,
    cancellation_certificate_status character varying(20),
    cancellation_certificate_reviewed_at timestamp without time zone,
    cancellation_certificate_reviewed_by bigint,
    cancellation_certificate_rejection_reason character varying(500),
    cancellation_certificate_resubmitted_at timestamp without time zone,
    cancellation_certificate_submitted_by_student_id bigint,
    teacher_feedback text,
    rating integer,
    review text,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    payment_status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    deleted_at timestamp without time zone,
    CONSTRAINT lessons_payment_status_check CHECK (((payment_status)::text = ANY (ARRAY['pending'::text, 'paid'::text, 'failed'::text, 'refunded'::text]))),
    CONSTRAINT lessons_status_check CHECK (((status)::text = ANY (ARRAY['pending'::text, 'confirmed'::text, 'completed'::text, 'cancelled'::text, 'no_show'::text, 'available'::text])))
);


--
-- Name: lessons_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.lessons_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: lessons_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.lessons_id_seq OWNED BY public.lessons.id;


--
-- Name: locations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.locations (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    address character varying(255) NOT NULL,
    city character varying(255) NOT NULL,
    postal_code character varying(255) NOT NULL,
    country character varying(255) NOT NULL,
    latitude numeric(10,8),
    longitude numeric(11,8),
    description text,
    facilities jsonb,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: locations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.locations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: locations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.locations_id_seq OWNED BY public.locations.id;


--
-- Name: login_attempts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.login_attempts (
    id bigint NOT NULL,
    user_id bigint,
    email character varying(255),
    successful boolean DEFAULT false NOT NULL,
    failure_reason character varying(50),
    ip_address character varying(45),
    forwarded_for character varying(500),
    user_agent text,
    device_type character varying(20),
    browser character varying(50),
    platform character varying(50),
    country_code character varying(2),
    country character varying(100),
    region character varying(100),
    city character varying(100),
    time_zone character varying(64),
    organisation character varying(150),
    accuracy_radius_km integer,
    created_at timestamp without time zone
);


--
-- Name: login_attempts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.login_attempts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: login_attempts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.login_attempts_id_seq OWNED BY public.login_attempts.id;


--
-- Name: migrations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.migrations (
    id bigint NOT NULL,
    migration character varying(255) NOT NULL,
    batch integer NOT NULL
);


--
-- Name: migrations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.migrations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: migrations_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.migrations_id_seq OWNED BY public.migrations.id;


--
-- Name: notifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.notifications (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    type character varying(255) NOT NULL,
    title character varying(255) NOT NULL,
    message text NOT NULL,
    data jsonb,
    read boolean DEFAULT false NOT NULL,
    read_at timestamp without time zone,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT notifications_type_check CHECK (((type)::text = ANY (ARRAY['replacement_request'::text, 'replacement_accepted'::text, 'replacement_rejected'::text, 'replacement_cancelled'::text, 'club_replacement_accepted'::text])))
);


--
-- Name: notifications_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.notifications_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: notifications_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.notifications_id_seq OWNED BY public.notifications.id;


--
-- Name: password_reset_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.password_reset_tokens (
    email character varying(255) NOT NULL,
    token character varying(255) NOT NULL,
    created_at timestamp without time zone
);


--
-- Name: payments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.payments (
    id bigint NOT NULL,
    lesson_id bigint NOT NULL,
    student_id bigint NOT NULL,
    amount numeric(10,2) NOT NULL,
    currency character varying(3) DEFAULT 'EUR'::character varying NOT NULL,
    payment_method character varying(255) NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    stripe_payment_intent_id character varying(255),
    failure_reason character varying(255),
    notes text,
    processed_at timestamp without time zone,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT payments_payment_method_check CHECK (((payment_method)::text = ANY (ARRAY['card'::text, 'bank_transfer'::text, 'cash'::text, 'paypal'::text]))),
    CONSTRAINT payments_status_check CHECK (((status)::text = ANY (ARRAY['pending'::text, 'processing'::text, 'succeeded'::text, 'failed'::text, 'canceled'::text])))
);


--
-- Name: payments_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: payments_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.payments_id_seq OWNED BY public.payments.id;


--
-- Name: payouts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.payouts (
    id bigint NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: payouts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.payouts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: payouts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.payouts_id_seq OWNED BY public.payouts.id;


--
-- Name: personal_access_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.personal_access_tokens (
    id bigint NOT NULL,
    tokenable_type character varying(255) NOT NULL,
    tokenable_id bigint NOT NULL,
    name text NOT NULL,
    token character varying(64) NOT NULL,
    abilities text,
    last_used_at timestamp without time zone,
    expires_at timestamp without time zone,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: personal_access_tokens_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.personal_access_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: personal_access_tokens_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.personal_access_tokens_id_seq OWNED BY public.personal_access_tokens.id;


--
-- Name: product_categories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.product_categories (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    slug character varying(255) NOT NULL,
    description text,
    icon character varying(255),
    color character varying(255) DEFAULT '#6B7280'::character varying NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: product_categories_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.product_categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: product_categories_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.product_categories_id_seq OWNED BY public.product_categories.id;


--
-- Name: products; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.products (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    category_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    description text,
    price numeric(8,2) NOT NULL,
    cost_price numeric(8,2),
    stock_quantity integer DEFAULT 0 NOT NULL,
    min_stock integer DEFAULT 5 NOT NULL,
    sku character varying(255),
    barcode character varying(255),
    images jsonb,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: products_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.products_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: products_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.products_id_seq OWNED BY public.products.id;


--
-- Name: profiles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.profiles (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    first_name character varying(255) NOT NULL,
    last_name character varying(255) NOT NULL,
    phone character varying(255),
    date_of_birth date,
    gender character varying(255),
    address text,
    city character varying(255),
    postal_code character varying(255),
    country character varying(255) DEFAULT 'France'::character varying NOT NULL,
    emergency_contact_name character varying(255),
    emergency_contact_phone character varying(255),
    medical_notes text,
    avatar character varying(255),
    bio text,
    preferences jsonb,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    deleted_at timestamp without time zone,
    CONSTRAINT profiles_gender_check CHECK (((gender)::text = ANY (ARRAY['male'::text, 'female'::text, 'other'::text])))
);


--
-- Name: profiles_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.profiles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: profiles_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.profiles_id_seq OWNED BY public.profiles.id;


--
-- Name: recurring_slot_subscriptions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.recurring_slot_subscriptions (
    id bigint NOT NULL,
    recurring_slot_id bigint NOT NULL,
    subscription_instance_id bigint NOT NULL,
    start_date date NOT NULL,
    end_date date NOT NULL,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT recurring_slot_subscriptions_status_check CHECK (((status)::text = ANY (ARRAY['active'::text, 'expired'::text, 'cancelled'::text])))
);


--
-- Name: recurring_slot_subscriptions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.recurring_slot_subscriptions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: recurring_slot_subscriptions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.recurring_slot_subscriptions_id_seq OWNED BY public.recurring_slot_subscriptions.id;


--
-- Name: recurring_slots; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.recurring_slots (
    id bigint NOT NULL,
    student_id bigint,
    teacher_id bigint NOT NULL,
    club_id bigint NOT NULL,
    course_type_id bigint,
    rrule text NOT NULL,
    reference_start_time timestamp without time zone NOT NULL,
    duration_minutes integer NOT NULL,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    notes text,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT recurring_slots_status_check CHECK (((status)::text = ANY (ARRAY['active'::text, 'paused'::text, 'cancelled'::text, 'expired'::text])))
);


--
-- Name: recurring_slots_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.recurring_slots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: recurring_slots_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.recurring_slots_id_seq OWNED BY public.recurring_slots.id;


--
-- Name: sessions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.sessions (
    id character varying(255) NOT NULL,
    user_id bigint,
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);


--
-- Name: skills; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.skills (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    category character varying(255) NOT NULL,
    activity_type_id bigint,
    description text,
    icon character varying(255),
    levels jsonb,
    requirements jsonb,
    is_active boolean DEFAULT true NOT NULL,
    sort_order integer DEFAULT 0 NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT skills_category_check CHECK (((category)::text = ANY (ARRAY['technical'::text, 'pedagogical'::text, 'management'::text, 'communication'::text, 'technology'::text])))
);


--
-- Name: skills_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.skills_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: skills_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.skills_id_seq OWNED BY public.skills.id;


--
-- Name: social_posts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.social_posts (
    id bigint NOT NULL,
    club_id bigint,
    scheduled_at date NOT NULL,
    type character varying(32) DEFAULT 'Conseil'::character varying NOT NULL,
    text text NOT NULL,
    image_prompt text NOT NULL,
    image_path character varying(512),
    status character varying(32) DEFAULT 'draft'::character varying NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: social_posts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.social_posts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: social_posts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.social_posts_id_seq OWNED BY public.social_posts.id;


--
-- Name: student_disciplines; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.student_disciplines (
    id bigint NOT NULL,
    student_id bigint NOT NULL,
    discipline_id bigint NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: student_disciplines_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.student_disciplines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: student_disciplines_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.student_disciplines_id_seq OWNED BY public.student_disciplines.id;


--
-- Name: student_family_links; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.student_family_links (
    id bigint NOT NULL,
    primary_student_id bigint NOT NULL,
    linked_student_id bigint NOT NULL,
    relationship_type character varying(50),
    created_by bigint,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: student_family_links_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.student_family_links_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: student_family_links_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.student_family_links_id_seq OWNED BY public.student_family_links.id;


--
-- Name: student_medical_documents; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.student_medical_documents (
    id bigint NOT NULL,
    student_id bigint NOT NULL,
    document_type character varying(255) NOT NULL,
    file_path character varying(255) NOT NULL,
    file_name character varying(255) NOT NULL,
    expiry_date date,
    renewal_frequency character varying(255),
    notes text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: student_medical_documents_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.student_medical_documents_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: student_medical_documents_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.student_medical_documents_id_seq OWNED BY public.student_medical_documents.id;


--
-- Name: student_preferences; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.student_preferences (
    id bigint NOT NULL,
    student_id bigint NOT NULL,
    discipline_id bigint NOT NULL,
    course_type_id bigint NOT NULL,
    is_preferred boolean DEFAULT false NOT NULL,
    priority_level integer DEFAULT 1 NOT NULL,
    notes text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: student_preferences_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.student_preferences_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: student_preferences_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.student_preferences_id_seq OWNED BY public.student_preferences.id;


--
-- Name: students; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.students (
    id bigint NOT NULL,
    user_id bigint,
    invite_code character varying(12),
    invite_code_expires_at timestamp without time zone,
    linked_by_user_id bigint,
    linked_at timestamp without time zone,
    first_name character varying(255),
    last_name character varying(255),
    date_of_birth date,
    phone character varying(255),
    club_id bigint,
    level character varying(255),
    goals text,
    preferred_disciplines jsonb,
    preferred_levels jsonb,
    preferred_formats jsonb,
    location character varying(255),
    max_price numeric(10,2),
    max_distance integer,
    notifications_enabled boolean DEFAULT true NOT NULL,
    medical_info text,
    preferences jsonb,
    total_lessons integer DEFAULT 0 NOT NULL,
    total_spent numeric(10,2) DEFAULT 0.00 NOT NULL,
    emergency_contacts jsonb,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    deleted_at timestamp without time zone,
    CONSTRAINT students_level_check CHECK (((level)::text = ANY (ARRAY['debutant'::text, 'intermediaire'::text, 'avance'::text, 'expert'::text])))
);


--
-- Name: students_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.students_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: students_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.students_id_seq OWNED BY public.students.id;


--
-- Name: subscription_course_types; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscription_course_types (
    id bigint NOT NULL,
    subscription_id bigint NOT NULL,
    discipline_id bigint NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: subscription_course_types_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subscription_course_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subscription_course_types_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subscription_course_types_id_seq OWNED BY public.subscription_course_types.id;


--
-- Name: subscription_instance_students; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscription_instance_students (
    id bigint NOT NULL,
    subscription_instance_id bigint NOT NULL,
    student_id bigint NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: subscription_instance_students_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subscription_instance_students_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subscription_instance_students_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subscription_instance_students_id_seq OWNED BY public.subscription_instance_students.id;


--
-- Name: subscription_instances; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscription_instances (
    id bigint NOT NULL,
    subscription_id bigint NOT NULL,
    lessons_used integer DEFAULT 0 NOT NULL,
    manual_lessons_used integer,
    lessons_used_reset_at timestamp without time zone,
    started_at date NOT NULL,
    expires_at date,
    date_paiement date,
    montant numeric(10,2),
    teacher_id bigint,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    is_last_subscription boolean DEFAULT false NOT NULL,
    stripe_checkout_session_id character varying(255),
    est_legacy boolean DEFAULT false NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT subscription_instances_status_check CHECK (((status)::text = ANY (ARRAY['active'::text, 'completed'::text, 'expired'::text, 'cancelled'::text])))
);


--
-- Name: subscription_instances_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subscription_instances_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subscription_instances_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subscription_instances_id_seq OWNED BY public.subscription_instances.id;


--
-- Name: subscription_lessons; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscription_lessons (
    id bigint NOT NULL,
    subscription_instance_id bigint NOT NULL,
    lesson_id bigint NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: subscription_lessons_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subscription_lessons_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subscription_lessons_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subscription_lessons_id_seq OWNED BY public.subscription_lessons.id;


--
-- Name: subscription_rebalances; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscription_rebalances (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    student_ids jsonb NOT NULL,
    instance_ids jsonb NOT NULL,
    before jsonb NOT NULL,
    after jsonb NOT NULL,
    summary jsonb NOT NULL,
    applied_by bigint,
    reverted_at timestamp without time zone,
    reverted_by bigint,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: subscription_rebalances_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subscription_rebalances_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subscription_rebalances_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subscription_rebalances_id_seq OWNED BY public.subscription_rebalances.id;


--
-- Name: subscription_recurring_slots; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscription_recurring_slots (
    id bigint NOT NULL,
    subscription_instance_id bigint NOT NULL,
    open_slot_id bigint,
    teacher_id bigint NOT NULL,
    student_id bigint NOT NULL,
    day_of_week integer NOT NULL,
    start_time time without time zone NOT NULL,
    end_time time without time zone NOT NULL,
    recurring_interval integer DEFAULT 1 NOT NULL,
    start_date date NOT NULL,
    end_date date NOT NULL,
    end_locked_at timestamp without time zone,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    notes text,
    skipped_dates jsonb,
    last_generated_at timestamp without time zone,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT subscription_recurring_slots_status_check CHECK (((status)::text = ANY (ARRAY['active'::text, 'cancelled'::text, 'expired'::text, 'completed'::text])))
);


--
-- Name: subscription_recurring_slots_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subscription_recurring_slots_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subscription_recurring_slots_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subscription_recurring_slots_id_seq OWNED BY public.subscription_recurring_slots.id;


--
-- Name: subscription_template_course_types; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscription_template_course_types (
    id bigint NOT NULL,
    subscription_template_id bigint NOT NULL,
    course_type_id bigint NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: subscription_template_course_types_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subscription_template_course_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subscription_template_course_types_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subscription_template_course_types_id_seq OWNED BY public.subscription_template_course_types.id;


--
-- Name: subscription_templates; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscription_templates (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    model_number character varying(255) NOT NULL,
    stripe_enabled boolean DEFAULT false NOT NULL,
    stripe_product_id character varying(255),
    stripe_price_id character varying(255),
    total_lessons integer NOT NULL,
    free_lessons integer DEFAULT 0 NOT NULL,
    price numeric(10,2) NOT NULL,
    validity_months integer DEFAULT 12 NOT NULL,
    validity_value integer,
    validity_unit character varying(255) DEFAULT 'months'::character varying,
    is_active boolean DEFAULT true NOT NULL,
    warning_at_session smallint,
    cancellation_deadline_hours smallint,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT subscription_templates_validity_unit_check CHECK (((validity_unit)::text = ANY (ARRAY['weeks'::text, 'months'::text])))
);


--
-- Name: subscription_templates_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subscription_templates_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subscription_templates_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subscription_templates_id_seq OWNED BY public.subscription_templates.id;


--
-- Name: subscriptions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscriptions (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    subscription_template_id bigint,
    subscription_number character varying(255),
    name character varying(255),
    total_lessons integer,
    free_lessons integer DEFAULT 0,
    price numeric(10,2),
    validity_months integer DEFAULT 12 NOT NULL,
    description text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    deleted_at timestamp without time zone
);


--
-- Name: subscriptions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.subscriptions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: subscriptions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.subscriptions_id_seq OWNED BY public.subscriptions.id;


--
-- Name: teacher_certifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.teacher_certifications (
    id bigint NOT NULL,
    teacher_id bigint NOT NULL,
    certification_id bigint NOT NULL,
    obtained_date date NOT NULL,
    expiry_date date,
    certificate_number character varying(255),
    issuing_authority character varying(255),
    certificate_file character varying(255),
    notes text,
    is_valid boolean DEFAULT true NOT NULL,
    renewal_required boolean DEFAULT false NOT NULL,
    renewal_reminder_date date,
    is_verified boolean DEFAULT false NOT NULL,
    verified_by bigint,
    verified_at date,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: teacher_certifications_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.teacher_certifications_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: teacher_certifications_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.teacher_certifications_id_seq OWNED BY public.teacher_certifications.id;


--
-- Name: teacher_contracts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.teacher_contracts (
    id bigint NOT NULL,
    teacher_id bigint NOT NULL,
    club_id bigint NOT NULL,
    contract_type character varying(255) DEFAULT 'permanent'::character varying NOT NULL,
    start_date date NOT NULL,
    end_date date,
    max_hours_per_week integer,
    min_hours_per_week integer,
    hourly_rate numeric(8,2) NOT NULL,
    allowed_disciplines jsonb,
    restricted_disciplines jsonb,
    preferred_facilities jsonb,
    unavailable_days jsonb,
    earliest_start_time time without time zone,
    latest_end_time time without time zone,
    can_teach_weekends boolean DEFAULT false NOT NULL,
    can_teach_holidays boolean DEFAULT false NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    notes text,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT teacher_contracts_contract_type_check CHECK (((contract_type)::text = ANY (ARRAY['permanent'::text, 'temporary'::text, 'freelance'::text, 'seasonal'::text])))
);


--
-- Name: teacher_contracts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.teacher_contracts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: teacher_contracts_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.teacher_contracts_id_seq OWNED BY public.teacher_contracts.id;


--
-- Name: teacher_disciplines; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.teacher_disciplines (
    id bigint NOT NULL,
    teacher_id bigint NOT NULL,
    discipline_id bigint NOT NULL,
    level character varying(255) DEFAULT 'intermediate'::character varying NOT NULL,
    certifications text,
    is_primary boolean DEFAULT false NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: teacher_disciplines_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.teacher_disciplines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: teacher_disciplines_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.teacher_disciplines_id_seq OWNED BY public.teacher_disciplines.id;


--
-- Name: teacher_skills; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.teacher_skills (
    id bigint NOT NULL,
    teacher_id bigint NOT NULL,
    skill_id bigint NOT NULL,
    level character varying(255) NOT NULL,
    experience_years integer DEFAULT 0 NOT NULL,
    acquired_date date,
    last_practiced date,
    notes text,
    evidence jsonb,
    is_verified boolean DEFAULT false NOT NULL,
    verified_by bigint,
    verified_at date,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT teacher_skills_level_check CHECK (((level)::text = ANY (ARRAY['beginner'::text, 'intermediate'::text, 'advanced'::text, 'expert'::text, 'master'::text])))
);


--
-- Name: teacher_skills_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.teacher_skills_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: teacher_skills_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.teacher_skills_id_seq OWNED BY public.teacher_skills.id;


--
-- Name: teachers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.teachers (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    club_id bigint,
    color character varying(7),
    specialties jsonb,
    experience_years integer DEFAULT 0 NOT NULL,
    certifications jsonb,
    hourly_rate numeric(8,2) DEFAULT 0.00 NOT NULL,
    bio text,
    is_available boolean DEFAULT true NOT NULL,
    max_travel_distance integer DEFAULT 50 NOT NULL,
    preferred_locations jsonb,
    stripe_account_id character varying(255),
    rating numeric(3,2) DEFAULT 0.00 NOT NULL,
    total_lessons integer DEFAULT 0 NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    deleted_at timestamp without time zone
);


--
-- Name: teachers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.teachers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: teachers_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.teachers_id_seq OWNED BY public.teachers.id;


--
-- Name: time_blocks; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.time_blocks (
    id bigint NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: time_blocks_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.time_blocks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: time_blocks_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.time_blocks_id_seq OWNED BY public.time_blocks.id;


--
-- Name: transaction_items; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.transaction_items (
    id bigint NOT NULL,
    transaction_id bigint NOT NULL,
    product_id bigint,
    item_name character varying(255) NOT NULL,
    quantity integer NOT NULL,
    unit_price numeric(8,2) NOT NULL,
    total_price numeric(8,2) NOT NULL,
    discount numeric(8,2) DEFAULT 0.00 NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: transaction_items_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.transaction_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: transaction_items_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.transaction_items_id_seq OWNED BY public.transaction_items.id;


--
-- Name: transactions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.transactions (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    cash_register_id bigint NOT NULL,
    user_id bigint NOT NULL,
    type character varying(255) NOT NULL,
    amount numeric(10,2) NOT NULL,
    payment_method character varying(255) NOT NULL,
    description text,
    reference character varying(255),
    metadata jsonb,
    processed_at timestamp without time zone NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT transactions_payment_method_check CHECK (((payment_method)::text = ANY (ARRAY['cash'::text, 'card'::text, 'transfer'::text, 'check'::text, 'multiple'::text]))),
    CONSTRAINT transactions_type_check CHECK (((type)::text = ANY (ARRAY['sale'::text, 'refund'::text, 'expense'::text, 'deposit'::text])))
);


--
-- Name: transactions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.transactions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: transactions_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.transactions_id_seq OWNED BY public.transactions.id;


--
-- Name: trusted_devices; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.trusted_devices (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    token_hash character varying(64) NOT NULL,
    user_agent character varying(500),
    ip_address character varying(45),
    last_used_at timestamp without time zone,
    expires_at timestamp without time zone NOT NULL,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: trusted_devices_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.trusted_devices_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: trusted_devices_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.trusted_devices_id_seq OWNED BY public.trusted_devices.id;


--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    first_name character varying(255),
    last_name character varying(255),
    email character varying(255) NOT NULL,
    email_verified_at timestamp without time zone,
    qr_code character varying(255),
    qr_code_generated_at timestamp without time zone,
    password character varying(255) NOT NULL,
    remember_token character varying(100),
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    role character varying(255) NOT NULL,
    phone character varying(255),
    address character varying(255),
    street character varying(255),
    street_number character varying(255),
    street_box character varying(255),
    postal_code character varying(255),
    city character varying(255),
    country character varying(255) DEFAULT 'Belgium'::character varying NOT NULL,
    birth_date date,
    niss character varying(255),
    bank_account character varying(255),
    bank_account_number character varying(255),
    experience_start_date date,
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    two_factor_secret text,
    two_factor_recovery_codes text,
    two_factor_confirmed_at timestamp without time zone,
    household_root_id bigint,
    CONSTRAINT users_role_check CHECK (((role)::text = ANY (ARRAY['admin'::text, 'teacher'::text, 'student'::text, 'club'::text])))
);


--
-- Name: users_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: users_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.users_id_seq OWNED BY public.users.id;


--
-- Name: volunteer_expense_limits; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.volunteer_expense_limits (
    id bigint NOT NULL,
    year integer NOT NULL,
    daily_amount numeric(8,2) NOT NULL,
    yearly_amount numeric(8,2) NOT NULL,
    yearly_special_categories numeric(8,2),
    yearly_health_sector numeric(8,2),
    source_url character varying(255),
    fetched_at timestamp without time zone,
    created_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: volunteer_expense_limits_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.volunteer_expense_limits_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: volunteer_expense_limits_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.volunteer_expense_limits_id_seq OWNED BY public.volunteer_expense_limits.id;


--
-- Name: volunteer_letter_sends; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.volunteer_letter_sends (
    id bigint NOT NULL,
    club_id bigint NOT NULL,
    teacher_id bigint NOT NULL,
    sent_by_user_id bigint,
    recipient_email character varying(255) NOT NULL,
    status character varying(255) DEFAULT 'pending'::character varying NOT NULL,
    error_message text,
    sent_at timestamp without time zone,
    created_at timestamp without time zone,
    updated_at timestamp without time zone,
    CONSTRAINT volunteer_letter_sends_status_check CHECK (((status)::text = ANY (ARRAY['pending'::text, 'sent'::text, 'failed'::text])))
);


--
-- Name: volunteer_letter_sends_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.volunteer_letter_sends_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: volunteer_letter_sends_id_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.volunteer_letter_sends_id_seq OWNED BY public.volunteer_letter_sends.id;


--
-- Name: activity_types id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_types ALTER COLUMN id SET DEFAULT nextval('public.activity_types_id_seq'::regclass);


--
-- Name: app_settings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_settings ALTER COLUMN id SET DEFAULT nextval('public.app_settings_id_seq'::regclass);


--
-- Name: audit_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audit_logs ALTER COLUMN id SET DEFAULT nextval('public.audit_logs_id_seq'::regclass);


--
-- Name: availabilities id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.availabilities ALTER COLUMN id SET DEFAULT nextval('public.availabilities_id_seq'::regclass);


--
-- Name: bookings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bookings ALTER COLUMN id SET DEFAULT nextval('public.bookings_id_seq'::regclass);


--
-- Name: cash_registers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cash_registers ALTER COLUMN id SET DEFAULT nextval('public.cash_registers_id_seq'::regclass);


--
-- Name: certifications id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.certifications ALTER COLUMN id SET DEFAULT nextval('public.certifications_id_seq'::regclass);


--
-- Name: club_activity_types id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_activity_types ALTER COLUMN id SET DEFAULT nextval('public.club_activity_types_id_seq'::regclass);


--
-- Name: club_closure_days id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_closure_days ALTER COLUMN id SET DEFAULT nextval('public.club_closure_days_id_seq'::regclass);


--
-- Name: club_closure_requests id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_closure_requests ALTER COLUMN id SET DEFAULT nextval('public.club_closure_requests_id_seq'::regclass);


--
-- Name: club_communication_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_communication_logs ALTER COLUMN id SET DEFAULT nextval('public.club_communication_logs_id_seq'::regclass);


--
-- Name: club_custom_specialties id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_custom_specialties ALTER COLUMN id SET DEFAULT nextval('public.club_custom_specialties_id_seq'::regclass);


--
-- Name: club_disciplines id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_disciplines ALTER COLUMN id SET DEFAULT nextval('public.club_disciplines_id_seq'::regclass);


--
-- Name: club_facilities id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_facilities ALTER COLUMN id SET DEFAULT nextval('public.club_facilities_id_seq'::regclass);


--
-- Name: club_managers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_managers ALTER COLUMN id SET DEFAULT nextval('public.club_managers_id_seq'::regclass);


--
-- Name: club_open_slot_course_types id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_open_slot_course_types ALTER COLUMN id SET DEFAULT nextval('public.club_open_slot_course_types_id_seq'::regclass);


--
-- Name: club_open_slots id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_open_slots ALTER COLUMN id SET DEFAULT nextval('public.club_open_slots_id_seq'::regclass);


--
-- Name: club_payroll_snapshots id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_payroll_snapshots ALTER COLUMN id SET DEFAULT nextval('public.club_payroll_snapshots_id_seq'::regclass);


--
-- Name: club_settings id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_settings ALTER COLUMN id SET DEFAULT nextval('public.club_settings_id_seq'::regclass);


--
-- Name: club_students id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_students ALTER COLUMN id SET DEFAULT nextval('public.club_students_id_seq'::regclass);


--
-- Name: club_teachers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_teachers ALTER COLUMN id SET DEFAULT nextval('public.club_teachers_id_seq'::regclass);


--
-- Name: club_user id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_user ALTER COLUMN id SET DEFAULT nextval('public.club_user_id_seq'::regclass);


--
-- Name: clubs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.clubs ALTER COLUMN id SET DEFAULT nextval('public.clubs_id_seq'::regclass);


--
-- Name: course_assignments id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.course_assignments ALTER COLUMN id SET DEFAULT nextval('public.course_assignments_id_seq'::regclass);


--
-- Name: course_slots id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.course_slots ALTER COLUMN id SET DEFAULT nextval('public.course_slots_id_seq'::regclass);


--
-- Name: course_types id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.course_types ALTER COLUMN id SET DEFAULT nextval('public.course_types_id_seq'::regclass);


--
-- Name: disciplines id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.disciplines ALTER COLUMN id SET DEFAULT nextval('public.disciplines_id_seq'::regclass);


--
-- Name: facilities id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.facilities ALTER COLUMN id SET DEFAULT nextval('public.facilities_id_seq'::regclass);


--
-- Name: failed_jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);


--
-- Name: google_calendar_tokens id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.google_calendar_tokens ALTER COLUMN id SET DEFAULT nextval('public.google_calendar_tokens_id_seq'::regclass);


--
-- Name: invoices id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoices ALTER COLUMN id SET DEFAULT nextval('public.invoices_id_seq'::regclass);


--
-- Name: jobs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);


--
-- Name: lesson_action_logs id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_action_logs ALTER COLUMN id SET DEFAULT nextval('public.lesson_action_logs_id_seq'::regclass);


--
-- Name: lesson_movement_histories id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_movement_histories ALTER COLUMN id SET DEFAULT nextval('public.lesson_movement_histories_id_seq'::regclass);


--
-- Name: lesson_recurring_slots id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_recurring_slots ALTER COLUMN id SET DEFAULT nextval('public.lesson_recurring_slots_id_seq'::regclass);


--
-- Name: lesson_replacements id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_replacements ALTER COLUMN id SET DEFAULT nextval('public.lesson_replacements_id_seq'::regclass);


--
-- Name: lesson_student id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_student ALTER COLUMN id SET DEFAULT nextval('public.lesson_student_id_seq'::regclass);


--
-- Name: lessons id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lessons ALTER COLUMN id SET DEFAULT nextval('public.lessons_id_seq'::regclass);


--
-- Name: locations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.locations ALTER COLUMN id SET DEFAULT nextval('public.locations_id_seq'::regclass);


--
-- Name: login_attempts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.login_attempts ALTER COLUMN id SET DEFAULT nextval('public.login_attempts_id_seq'::regclass);


--
-- Name: migrations id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);


--
-- Name: notifications id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notifications ALTER COLUMN id SET DEFAULT nextval('public.notifications_id_seq'::regclass);


--
-- Name: payments id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments ALTER COLUMN id SET DEFAULT nextval('public.payments_id_seq'::regclass);


--
-- Name: payouts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payouts ALTER COLUMN id SET DEFAULT nextval('public.payouts_id_seq'::regclass);


--
-- Name: personal_access_tokens id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personal_access_tokens ALTER COLUMN id SET DEFAULT nextval('public.personal_access_tokens_id_seq'::regclass);


--
-- Name: product_categories id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_categories ALTER COLUMN id SET DEFAULT nextval('public.product_categories_id_seq'::regclass);


--
-- Name: products id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products ALTER COLUMN id SET DEFAULT nextval('public.products_id_seq'::regclass);


--
-- Name: profiles id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.profiles ALTER COLUMN id SET DEFAULT nextval('public.profiles_id_seq'::regclass);


--
-- Name: recurring_slot_subscriptions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recurring_slot_subscriptions ALTER COLUMN id SET DEFAULT nextval('public.recurring_slot_subscriptions_id_seq'::regclass);


--
-- Name: recurring_slots id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recurring_slots ALTER COLUMN id SET DEFAULT nextval('public.recurring_slots_id_seq'::regclass);


--
-- Name: skills id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.skills ALTER COLUMN id SET DEFAULT nextval('public.skills_id_seq'::regclass);


--
-- Name: social_posts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.social_posts ALTER COLUMN id SET DEFAULT nextval('public.social_posts_id_seq'::regclass);


--
-- Name: student_disciplines id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_disciplines ALTER COLUMN id SET DEFAULT nextval('public.student_disciplines_id_seq'::regclass);


--
-- Name: student_family_links id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_family_links ALTER COLUMN id SET DEFAULT nextval('public.student_family_links_id_seq'::regclass);


--
-- Name: student_medical_documents id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_medical_documents ALTER COLUMN id SET DEFAULT nextval('public.student_medical_documents_id_seq'::regclass);


--
-- Name: student_preferences id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_preferences ALTER COLUMN id SET DEFAULT nextval('public.student_preferences_id_seq'::regclass);


--
-- Name: students id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.students ALTER COLUMN id SET DEFAULT nextval('public.students_id_seq'::regclass);


--
-- Name: subscription_course_types id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_course_types ALTER COLUMN id SET DEFAULT nextval('public.subscription_course_types_id_seq'::regclass);


--
-- Name: subscription_instance_students id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_instance_students ALTER COLUMN id SET DEFAULT nextval('public.subscription_instance_students_id_seq'::regclass);


--
-- Name: subscription_instances id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_instances ALTER COLUMN id SET DEFAULT nextval('public.subscription_instances_id_seq'::regclass);


--
-- Name: subscription_lessons id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_lessons ALTER COLUMN id SET DEFAULT nextval('public.subscription_lessons_id_seq'::regclass);


--
-- Name: subscription_rebalances id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_rebalances ALTER COLUMN id SET DEFAULT nextval('public.subscription_rebalances_id_seq'::regclass);


--
-- Name: subscription_recurring_slots id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_recurring_slots ALTER COLUMN id SET DEFAULT nextval('public.subscription_recurring_slots_id_seq'::regclass);


--
-- Name: subscription_template_course_types id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_template_course_types ALTER COLUMN id SET DEFAULT nextval('public.subscription_template_course_types_id_seq'::regclass);


--
-- Name: subscription_templates id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_templates ALTER COLUMN id SET DEFAULT nextval('public.subscription_templates_id_seq'::regclass);


--
-- Name: subscriptions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscriptions ALTER COLUMN id SET DEFAULT nextval('public.subscriptions_id_seq'::regclass);


--
-- Name: teacher_certifications id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_certifications ALTER COLUMN id SET DEFAULT nextval('public.teacher_certifications_id_seq'::regclass);


--
-- Name: teacher_contracts id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_contracts ALTER COLUMN id SET DEFAULT nextval('public.teacher_contracts_id_seq'::regclass);


--
-- Name: teacher_disciplines id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_disciplines ALTER COLUMN id SET DEFAULT nextval('public.teacher_disciplines_id_seq'::regclass);


--
-- Name: teacher_skills id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_skills ALTER COLUMN id SET DEFAULT nextval('public.teacher_skills_id_seq'::regclass);


--
-- Name: teachers id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teachers ALTER COLUMN id SET DEFAULT nextval('public.teachers_id_seq'::regclass);


--
-- Name: time_blocks id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.time_blocks ALTER COLUMN id SET DEFAULT nextval('public.time_blocks_id_seq'::regclass);


--
-- Name: transaction_items id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.transaction_items ALTER COLUMN id SET DEFAULT nextval('public.transaction_items_id_seq'::regclass);


--
-- Name: transactions id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.transactions ALTER COLUMN id SET DEFAULT nextval('public.transactions_id_seq'::regclass);


--
-- Name: trusted_devices id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.trusted_devices ALTER COLUMN id SET DEFAULT nextval('public.trusted_devices_id_seq'::regclass);


--
-- Name: users id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users ALTER COLUMN id SET DEFAULT nextval('public.users_id_seq'::regclass);


--
-- Name: volunteer_expense_limits id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.volunteer_expense_limits ALTER COLUMN id SET DEFAULT nextval('public.volunteer_expense_limits_id_seq'::regclass);


--
-- Name: volunteer_letter_sends id; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.volunteer_letter_sends ALTER COLUMN id SET DEFAULT nextval('public.volunteer_letter_sends_id_seq'::regclass);


--
-- Data for Name: activity_types; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.activity_types (id, name, slug, description, icon, color, is_active, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: app_settings; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.app_settings (id, app_name, primary_color, secondary_color, accent_color, logo_url, logo_path, app_description, contact_email, contact_phone, social_links, is_active, created_at, updated_at, key, value, type, "group") FROM stdin;
\.


--
-- Data for Name: audit_logs; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.audit_logs (id, user_id, action, model_type, model_id, data, ip_address, user_agent, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: availabilities; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.availabilities (id, teacher_id, location_id, start_time, end_time, is_available, notes, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: bookings; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.bookings (id, student_id, lesson_id, status, booked_at, confirmed_at, cancelled_at, notes, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: cache; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.cache (key, value, expiration) FROM stdin;
\.


--
-- Data for Name: cache_locks; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.cache_locks (key, owner, expiration) FROM stdin;
\.


--
-- Data for Name: cash_registers; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.cash_registers (id, club_id, name, location, is_active, current_balance, last_closing_at, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: certifications; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.certifications (id, name, issuing_authority, category, activity_type_id, validity_years, requirements, description, icon, is_active, sort_order, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: club_activity_types; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_activity_types (id, club_id, activity_type_id, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: club_closure_days; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_closure_days (id, club_id, closed_on, closed_by_user_id, detached_links, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: club_closure_requests; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_closure_requests (id, club_id, user_id, closed_on, action, confirmation_method, outcome, impacted_lessons, ip_address, forwarded_for, user_agent, device_type, browser, platform, country_code, country, region, city, time_zone, organisation, accuracy_radius_km, created_at) FROM stdin;
\.


--
-- Data for Name: club_communication_logs; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_communication_logs (id, club_id, sent_by_user_id, audience, selection_mode, selected_teacher_ids, selected_student_ids, subject, body, recipient_count, sent_count, failed_count, teacher_recipient_count, student_recipient_count, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: club_custom_specialties; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_custom_specialties (id, club_id, activity_type_id, name, description, duration_minutes, base_price, skill_levels, min_participants, max_participants, equipment_required, is_active, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: club_disciplines; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_disciplines (id, club_id, discipline_id, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: club_facilities; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_facilities (id, club_id, name, type, description, capacity, equipment, is_indoor, is_active, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: club_managers; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_managers (id, club_id, user_id, role, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: club_open_slot_course_types; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_open_slot_course_types (id, club_open_slot_id, course_type_id, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: club_open_slots; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_open_slots (id, club_id, day_of_week, start_time, end_time, discipline_id, max_capacity, max_slots, duration, price, is_active, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: club_payroll_snapshots; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_payroll_snapshots (id, club_id, year, month, is_current, calculation_version, teachers_count, total_commissions_dcl, total_commissions_ndcl, total_a_payer, statistics, payload, validated_by_user_id, validated_by_name, validated_at, validation_confirmation_method, revoked_by_user_id, revoked_by_name, revoked_at, revocation_reason, revocation_confirmation_method, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: club_settings; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_settings (id, club_id, feature_key, feature_name, feature_category, is_enabled, configuration, description, icon, sort_order, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: club_students; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_students (id, club_id, student_id, level, goals, medical_info, preferred_disciplines, is_active, is_blocked, subscription_creation_blocked, joined_at, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: club_teachers; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_teachers (id, club_id, teacher_id, allowed_disciplines, restricted_disciplines, hourly_rate, contract_type, is_active, joined_at, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: club_user; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.club_user (id, club_id, user_id, role, is_admin, joined_at, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: clubs; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.clubs (id, name, company_number, legal_representative_name, legal_representative_role, insurance_rc_company, insurance_rc_policy_number, insurance_additional_company, insurance_additional_policy_number, insurance_additional_details, expense_reimbursement_type, expense_reimbursement_details, description, email, phone, street, street_number, street_box, qr_code, qr_code_generated_at, address, city, postal_code, country, website, facilities, disciplines, activity_types, discipline_settings, schedule_config, max_students, subscription_price, default_subscription_total_lessons, default_subscription_free_lessons, default_subscription_price, default_subscription_validity_value, default_subscription_validity_unit, is_active, terms_and_conditions, created_at, updated_at, activity_type_id, seasonal_variation, weather_dependency, default_cancellation_deadline_hours) FROM stdin;
\.


--
-- Data for Name: course_assignments; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.course_assignments (id, course_slot_id, teacher_id, contract_id, assignment_date, status, hourly_rate, actual_duration, notes, confirmed_at, completed_at, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: course_slots; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.course_slots (id, club_id, facility_id, course_type_id, name, start_time, end_time, day_of_week, start_date, end_date, max_students, price, is_recurring, is_active, notes, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: course_types; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.course_types (id, club_id, name, description, duration, duration_minutes, is_individual, max_participants, is_active, price, created_at, updated_at, discipline_id) FROM stdin;
\.


--
-- Data for Name: disciplines; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.disciplines (id, name, description, is_active, created_at, updated_at, activity_type_id, slug, min_participants, max_participants, duration_minutes, equipment_required, skill_levels, base_price) FROM stdin;
\.


--
-- Data for Name: facilities; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.facilities (id, activity_type_id, name, type, capacity, dimensions, equipment, description, is_active, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: failed_jobs; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.failed_jobs (id, uuid, connection, queue, payload, exception, failed_at) FROM stdin;
\.


--
-- Data for Name: google_calendar_tokens; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.google_calendar_tokens (id, user_id, access_token, user_info, calendars, expires_at, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: invoices; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.invoices (id, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: job_batches; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.job_batches (id, name, total_jobs, pending_jobs, failed_jobs, failed_job_ids, options, cancelled_at, created_at, finished_at) FROM stdin;
\.


--
-- Data for Name: jobs; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.jobs (id, queue, payload, attempts, reserved_at, available_at, created_at) FROM stdin;
\.


--
-- Data for Name: lesson_action_logs; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.lesson_action_logs (id, club_id, lesson_id, student_id, subscription_instance_id, teacher_id, old_teacher_id, performed_by_user_id, performed_by_role, action, meta, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: lesson_movement_histories; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.lesson_movement_histories (id, club_id, lesson_id, event, update_scope, cascade_from_lesson_id, old_teacher_id, new_teacher_id, old_start_time, new_start_time, old_end_time, new_end_time, old_status, new_status, student_id, performed_by_user_id, performed_by_role, meta, created_at) FROM stdin;
\.


--
-- Data for Name: lesson_recurring_slots; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.lesson_recurring_slots (id, lesson_id, recurring_slot_id, subscription_instance_id, generated_at, generated_by, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: lesson_replacements; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.lesson_replacements (id, lesson_id, original_teacher_id, replacement_teacher_id, status, reason, notes, requested_at, responded_at, reminder_48h_sent_at, reminder_24h_sent_at, created_at, updated_at, validation_reminders_count, last_validation_reminder_at) FROM stdin;
\.


--
-- Data for Name: lesson_student; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.lesson_student (id, lesson_id, student_id, status, price, notes, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: lessons; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.lessons (id, club_id, teacher_id, student_id, course_type_id, location_id, start_time, end_time, status, cancelled_at, cancelled_by_user_id, cancelled_by_role, cancelled_subscription_instance_ids, est_legacy, deduct_from_subscription, recurrence_skipped_reason, date_paiement, montant, price, notes, cancellation_reason, cancellation_certificate_path, cancellation_count_in_subscription, cancellation_certificate_status, cancellation_certificate_reviewed_at, cancellation_certificate_reviewed_by, cancellation_certificate_rejection_reason, cancellation_certificate_resubmitted_at, cancellation_certificate_submitted_by_student_id, teacher_feedback, rating, review, created_at, updated_at, payment_status, deleted_at) FROM stdin;
\.


--
-- Data for Name: locations; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.locations (id, name, address, city, postal_code, country, latitude, longitude, description, facilities, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: login_attempts; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.login_attempts (id, user_id, email, successful, failure_reason, ip_address, forwarded_for, user_agent, device_type, browser, platform, country_code, country, region, city, time_zone, organisation, accuracy_radius_km, created_at) FROM stdin;
\.


--
-- Data for Name: migrations; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.migrations (id, migration, batch) FROM stdin;
1	0001_01_01_000000_create_users_table	1
2	0001_01_01_000001_create_cache_table	1
3	0001_01_01_000002_create_jobs_table	1
4	2025_01_15_000000_update_subscriptions_for_course_types_and_validity	1
5	2025_08_10_201702_create_profiles_table	1
6	2025_08_10_201707_create_teachers_table	1
7	2025_08_10_201712_create_students_table	1
8	2025_08_10_201717_create_course_types_table	1
9	2025_08_10_201722_create_locations_table	1
10	2025_08_10_201727_create_lessons_table	1
11	2025_08_10_201731_create_payments_table	1
12	2025_08_10_201735_create_invoices_table	1
13	2025_08_10_201744_create_availabilities_table	1
14	2025_08_10_201749_create_time_blocks_table	1
15	2025_08_10_201754_create_payouts_table	1
16	2025_08_10_201834_add_role_and_fields_to_users_table	1
17	2025_08_10_210550_create_personal_access_tokens_table	1
18	2025_08_11_041124_create_app_settings_table	1
19	2025_08_11_045535_add_payment_status_to_lessons_table	1
20	2025_08_11_142438_add_is_active_to_users_table	1
21	2025_08_12_043806_create_clubs_table	1
22	2025_08_12_043910_add_club_role_and_relationships	1
23	2025_08_12_203917_add_key_value_system_to_app_settings_table	1
24	2025_08_13_000000_update_subscriptions_for_course_types_and_validity	1
25	2025_08_13_100000_create_subscription_templates_table	1
26	2025_08_31_062955_add_preference_columns_to_students_table	1
27	2025_09_01_122803_allow_null_student_id_in_lessons_table	1
28	2025_09_01_131559_create_lesson_student_table	1
29	2025_09_01_172855_add_available_status_to_lessons_table	1
30	2025_09_05_192730_create_disciplines_table	1
31	2025_09_05_192818_modify_course_types_table_for_disciplines	1
32	2025_09_06_131412_create_audit_logs_table	1
33	2025_09_07_061339_create_club_user_table	1
34	2025_09_07_110546_create_activity_types_table	1
35	2025_09_07_110550_create_facilities_table	1
36	2025_09_07_110556_add_activity_type_to_clubs_table	1
37	2025_09_07_111716_create_cash_registers_table	1
38	2025_09_07_111720_create_product_categories_table	1
39	2025_09_07_111723_create_products_table	1
40	2025_09_07_111727_create_transactions_table	1
41	2025_09_07_111731_create_transaction_items_table	1
42	2025_09_07_112018_add_columns_to_disciplines_table	1
43	2025_09_07_112949_create_club_settings_table	1
44	2025_09_07_113147_create_skills_table	1
45	2025_09_07_113153_create_certifications_table	1
46	2025_09_07_113201_create_teacher_skills_table	1
47	2025_09_07_113208_create_teacher_certifications_table	1
48	2025_09_08_071425_create_club_activity_types_table	1
49	2025_09_08_071432_create_club_disciplines_table	1
50	2025_09_08_110132_create_student_disciplines_table	1
51	2025_09_08_110133_create_student_medical_documents_table	1
52	2025_09_08_130505_modify_students_level_column	1
53	2025_09_08_150012_create_club_teachers_table	1
54	2025_09_08_150021_create_club_students_table	1
55	2025_09_08_150026_create_teacher_disciplines_table	1
56	2025_09_08_150215_add_qr_code_to_users_table	1
57	2025_09_08_152713_add_qr_code_to_clubs_table	1
58	2025_09_08_171200_create_club_custom_specialties_table	1
59	2025_09_09_075103_add_contract_type_to_club_teacher_table	1
60	2025_09_09_142031_update_users_table_add_detailed_fields	1
61	2025_09_10_141508_create_student_preferences_table	1
62	2025_09_17_144552_add_street_fields_to_clubs_table	1
63	2025_09_17_190334_add_street_box_to_users_table	1
64	2025_09_20_090812_create_google_calendar_tokens_table	1
65	2025_09_20_100000_create_bookings_table	1
66	2025_09_26_175014_add_discipline_settings_to_clubs_table	1
67	2025_10_01_052132_add_activity_types_and_settings_to_clubs_table	1
68	2025_10_01_083928_create_club_open_slots_table	1
69	2025_10_04_140000_create_subscriptions_table	1
70	2025_10_06_201808_create_course_types_table_if_not_exists	1
71	2025_10_10_100000_create_club_open_slot_course_types_table	1
72	2025_10_10_100001_assign_default_course_types_to_existing_slots	1
73	2025_10_19_000000_add_club_id_to_lessons_table	1
74	2025_10_23_044356_add_max_slots_to_club_open_slots_table	1
75	2025_10_24_150000_create_lesson_replacements_table	1
76	2025_10_24_200000_add_date_of_birth_to_students_table	1
77	2025_10_25_142251_create_notifications_table	1
78	2025_10_28_205730_add_company_number_to_clubs_table	1
79	2025_10_28_210643_add_legal_fields_to_clubs_table	1
80	2025_10_28_210644_add_address_fields_to_users_table	1
81	2025_10_28_212731_create_volunteer_letter_sends_table	1
82	2025_10_28_214000_create_volunteer_expense_limits_table	1
83	2025_11_01_124929_add_subscription_defaults_to_clubs_table	1
84	2025_11_02_083136_add_validity_value_and_unit_to_subscription_templates	1
85	2025_11_02_111356_add_niss_bank_account_and_experience_start_to_users_table	1
86	2025_11_02_161402_add_performance_indexes_to_lessons_table	1
87	2025_11_02_180000_make_user_id_nullable_in_students_table	1
88	2025_11_03_114819_add_first_name_last_name_to_students_table	1
89	2025_11_03_161612_add_club_id_to_subscriptions_table_if_missing	1
90	2025_11_03_220000_fix_club_open_slot_course_types_discipline_mismatch	1
91	2025_11_03_230000_fix_course_types_prices_from_club_settings	1
92	2025_11_04_134407_migrate_legacy_disciplines_to_discipline_settings	1
93	2025_11_04_214111_create_subscription_recurring_slots_table_if_not_exists	1
94	2025_11_12_212651_add_primary_key_to_app_settings_table	1
95	2025_11_12_213208_add_missing_foreign_keys_to_database	1
96	2025_11_15_183705_create_recurring_slots_table	1
97	2025_11_15_183706_create_recurring_slot_subscriptions_table	1
98	2025_11_15_183707_create_lesson_recurring_slots_table	1
99	2025_11_17_214233_add_commission_fields_to_subscription_instances_table	1
100	2025_11_17_220000_add_commission_fields_to_lessons_table	1
101	2025_11_18_110000_ensure_subscription_template_id_in_subscriptions	1
102	2025_11_18_110001_make_subscriptions_columns_nullable_for_templates	1
103	2025_11_18_110002_ensure_validity_months_in_subscriptions	1
104	2025_11_18_120000_ensure_all_users_columns_exist	1
105	2025_11_19_100000_create_club_facilities_table	1
106	2025_11_19_100001_create_teacher_contracts_table	1
107	2025_11_19_100002_create_course_slots_table	1
108	2025_11_19_100003_create_course_assignments_table	1
109	2025_11_19_200000_add_description_to_locations_table	1
110	2025_11_19_200001_add_missing_columns_to_subscription_recurring_slots_table	1
111	2025_11_19_200002_add_student_id_index_to_subscription_instances_table	1
112	2025_11_19_200003_add_user_fields_if_missing	1
113	2025_11_23_192312_modify_users_email_unique_constraint	1
114	2025_11_24_201630_add_soft_deletes_to_subscriptions_table	1
115	2025_11_26_213200_add_phone_to_students_table	1
116	2025_11_30_200000_add_deduct_from_subscription_to_lessons_table	1
117	2025_12_06_172907_add_color_to_teachers_table	1
118	2025_12_11_010000_add_recurring_interval_to_subscription_recurring_slots_table	1
119	2025_12_29_221908_enforce_unique_email_in_users_table	1
120	2026_01_21_191652_create_student_family_links_table	1
121	2026_03_15_100000_add_warning_at_session_to_subscription_templates	1
122	2026_03_15_120000_add_recurrence_skipped_reason_to_lessons_table	1
123	2026_03_15_180000_add_manual_lessons_used_to_subscription_instances_table	1
124	2026_03_16_100000_add_block_flags_to_club_students	1
125	2026_03_16_140000_add_cancellation_fields_to_lessons_table	1
126	2026_03_16_202027_create_social_posts_table	1
127	2026_03_18_083000_add_stripe_checkout_session_id_to_subscription_instances_table	1
128	2026_03_18_091000_add_stripe_fields_to_subscription_templates_table	1
129	2026_03_18_092000_add_stripe_enabled_to_subscription_templates_table	1
130	2026_03_18_194158_add_cancellation_deadline_hours_to_subscription_templates_table	1
131	2026_03_18_194158_add_default_cancellation_deadline_hours_to_clubs_table	1
132	2026_03_20_100000_add_cancellation_certificate_review_to_lessons_table	1
133	2026_03_21_120000_add_cancellation_certificate_submitted_by_to_lessons_table	1
134	2026_03_22_120000_add_club_id_to_course_types_table	1
135	2026_04_01_180000_create_club_closure_days_table	1
136	2026_04_02_180000_create_club_communication_logs_table	1
137	2026_04_03_120000_add_selection_fields_to_club_communication_logs	1
138	2026_04_07_120000_add_reminder_sent_columns_to_lesson_replacements_table	1
139	2026_05_15_100000_add_lesson_cancellation_audit_columns	1
140	2026_05_15_140000_create_lesson_action_logs_table	1
141	2026_05_26_184500_add_invite_code_to_students_table	1
142	2026_05_27_090000_add_soft_deletes_to_lessons_table	1
143	2026_08_30_123000_add_last_generated_at_to_subscription_recurring_slots_table	1
144	2026_09_07_203000_create_lesson_movement_histories_table	1
145	2026_09_07_203100_add_teacher_columns_to_lesson_action_logs_table	1
146	2026_09_16_180000_add_skipped_dates_to_subscription_recurring_slots_table	1
147	2026_09_23_100000_add_lessons_used_reset_at_to_subscription_instances_table	1
148	2026_09_23_170000_add_audit_and_detached_links_to_club_closure_days_table	1
149	2026_09_23_180000_create_login_attempts_table	1
150	2026_09_23_190000_add_two_factor_columns_to_users_table	1
151	2026_09_23_190100_create_trusted_devices_table	1
152	2026_09_23_200000_create_club_closure_requests_table	1
153	2026_11_07_140000_create_subscription_rebalances_table	1
154	2026_11_10_100000_add_household_root_id_to_users_table	1
155	2026_11_11_100000_add_is_last_subscription_to_subscription_instances	1
156	2026_11_13_230000_add_end_locked_at_to_subscription_recurring_slots	1
157	2026_12_09_100000_add_validation_reminder_columns_to_lesson_replacements_table	1
158	2026_12_09_200000_create_club_payroll_snapshots_table	1
\.


--
-- Data for Name: notifications; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.notifications (id, user_id, type, title, message, data, read, read_at, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: password_reset_tokens; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.password_reset_tokens (email, token, created_at) FROM stdin;
\.


--
-- Data for Name: payments; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.payments (id, lesson_id, student_id, amount, currency, payment_method, status, stripe_payment_intent_id, failure_reason, notes, processed_at, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: payouts; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.payouts (id, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: personal_access_tokens; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.personal_access_tokens (id, tokenable_type, tokenable_id, name, token, abilities, last_used_at, expires_at, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: product_categories; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.product_categories (id, name, slug, description, icon, color, is_active, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: products; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.products (id, club_id, category_id, name, description, price, cost_price, stock_quantity, min_stock, sku, barcode, images, is_active, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: profiles; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.profiles (id, user_id, first_name, last_name, phone, date_of_birth, gender, address, city, postal_code, country, emergency_contact_name, emergency_contact_phone, medical_notes, avatar, bio, preferences, created_at, updated_at, deleted_at) FROM stdin;
\.


--
-- Data for Name: recurring_slot_subscriptions; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.recurring_slot_subscriptions (id, recurring_slot_id, subscription_instance_id, start_date, end_date, status, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: recurring_slots; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.recurring_slots (id, student_id, teacher_id, club_id, course_type_id, rrule, reference_start_time, duration_minutes, status, notes, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: sessions; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.sessions (id, user_id, ip_address, user_agent, payload, last_activity) FROM stdin;
\.


--
-- Data for Name: skills; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.skills (id, name, category, activity_type_id, description, icon, levels, requirements, is_active, sort_order, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: social_posts; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.social_posts (id, club_id, scheduled_at, type, text, image_prompt, image_path, status, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: student_disciplines; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.student_disciplines (id, student_id, discipline_id, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: student_family_links; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.student_family_links (id, primary_student_id, linked_student_id, relationship_type, created_by, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: student_medical_documents; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.student_medical_documents (id, student_id, document_type, file_path, file_name, expiry_date, renewal_frequency, notes, is_active, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: student_preferences; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.student_preferences (id, student_id, discipline_id, course_type_id, is_preferred, priority_level, notes, is_active, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: students; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.students (id, user_id, invite_code, invite_code_expires_at, linked_by_user_id, linked_at, first_name, last_name, date_of_birth, phone, club_id, level, goals, preferred_disciplines, preferred_levels, preferred_formats, location, max_price, max_distance, notifications_enabled, medical_info, preferences, total_lessons, total_spent, emergency_contacts, created_at, updated_at, deleted_at) FROM stdin;
\.


--
-- Data for Name: subscription_course_types; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.subscription_course_types (id, subscription_id, discipline_id, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: subscription_instance_students; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.subscription_instance_students (id, subscription_instance_id, student_id, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: subscription_instances; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.subscription_instances (id, subscription_id, lessons_used, manual_lessons_used, lessons_used_reset_at, started_at, expires_at, date_paiement, montant, teacher_id, status, is_last_subscription, stripe_checkout_session_id, est_legacy, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: subscription_lessons; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.subscription_lessons (id, subscription_instance_id, lesson_id, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: subscription_rebalances; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.subscription_rebalances (id, club_id, student_ids, instance_ids, before, after, summary, applied_by, reverted_at, reverted_by, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: subscription_recurring_slots; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.subscription_recurring_slots (id, subscription_instance_id, open_slot_id, teacher_id, student_id, day_of_week, start_time, end_time, recurring_interval, start_date, end_date, end_locked_at, status, notes, skipped_dates, last_generated_at, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: subscription_template_course_types; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.subscription_template_course_types (id, subscription_template_id, course_type_id, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: subscription_templates; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.subscription_templates (id, club_id, model_number, stripe_enabled, stripe_product_id, stripe_price_id, total_lessons, free_lessons, price, validity_months, validity_value, validity_unit, is_active, warning_at_session, cancellation_deadline_hours, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: subscriptions; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.subscriptions (id, club_id, subscription_template_id, subscription_number, name, total_lessons, free_lessons, price, validity_months, description, is_active, created_at, updated_at, deleted_at) FROM stdin;
\.


--
-- Data for Name: teacher_certifications; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.teacher_certifications (id, teacher_id, certification_id, obtained_date, expiry_date, certificate_number, issuing_authority, certificate_file, notes, is_valid, renewal_required, renewal_reminder_date, is_verified, verified_by, verified_at, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: teacher_contracts; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.teacher_contracts (id, teacher_id, club_id, contract_type, start_date, end_date, max_hours_per_week, min_hours_per_week, hourly_rate, allowed_disciplines, restricted_disciplines, preferred_facilities, unavailable_days, earliest_start_time, latest_end_time, can_teach_weekends, can_teach_holidays, is_active, notes, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: teacher_disciplines; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.teacher_disciplines (id, teacher_id, discipline_id, level, certifications, is_primary, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: teacher_skills; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.teacher_skills (id, teacher_id, skill_id, level, experience_years, acquired_date, last_practiced, notes, evidence, is_verified, verified_by, verified_at, is_active, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: teachers; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.teachers (id, user_id, club_id, color, specialties, experience_years, certifications, hourly_rate, bio, is_available, max_travel_distance, preferred_locations, stripe_account_id, rating, total_lessons, created_at, updated_at, deleted_at) FROM stdin;
\.


--
-- Data for Name: time_blocks; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.time_blocks (id, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: transaction_items; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.transaction_items (id, transaction_id, product_id, item_name, quantity, unit_price, total_price, discount, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: transactions; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.transactions (id, club_id, cash_register_id, user_id, type, amount, payment_method, description, reference, metadata, processed_at, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: trusted_devices; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.trusted_devices (id, user_id, token_hash, user_agent, ip_address, last_used_at, expires_at, created_at, updated_at) FROM stdin;
\.


--
-- Data for Name: users; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.users (id, name, first_name, last_name, email, email_verified_at, qr_code, qr_code_generated_at, password, remember_token, created_at, updated_at, role, phone, address, street, street_number, street_box, postal_code, city, country, birth_date, niss, bank_account, bank_account_number, experience_start_date, status, is_active, two_factor_secret, two_factor_recovery_codes, two_factor_confirmed_at, household_root_id) FROM stdin;
\.


--
-- Data for Name: volunteer_expense_limits; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.volunteer_expense_limits (id, year, daily_amount, yearly_amount, yearly_special_categories, yearly_health_sector, source_url, fetched_at, created_at, updated_at) FROM stdin;
1	2025	42.31	1692.51	3108.44	\N	https://conseilsuperieurvolontaires.belgium.be/fr/defraiements/plafonds-limites-indexes.htm	2026-12-09 17:58:24	2026-12-09 17:58:24	2026-12-09 17:58:24
\.


--
-- Data for Name: volunteer_letter_sends; Type: TABLE DATA; Schema: public; Owner: -
--

COPY public.volunteer_letter_sends (id, club_id, teacher_id, sent_by_user_id, recipient_email, status, error_message, sent_at, created_at, updated_at) FROM stdin;
\.


--
-- Name: activity_types_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.activity_types_id_seq', 1, true);


--
-- Name: app_settings_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.app_settings_id_seq', 1, true);


--
-- Name: audit_logs_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.audit_logs_id_seq', 1, true);


--
-- Name: availabilities_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.availabilities_id_seq', 1, true);


--
-- Name: bookings_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.bookings_id_seq', 1, true);


--
-- Name: cash_registers_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.cash_registers_id_seq', 1, true);


--
-- Name: certifications_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.certifications_id_seq', 1, true);


--
-- Name: club_activity_types_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_activity_types_id_seq', 1, true);


--
-- Name: club_closure_days_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_closure_days_id_seq', 1, true);


--
-- Name: club_closure_requests_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_closure_requests_id_seq', 1, true);


--
-- Name: club_communication_logs_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_communication_logs_id_seq', 1, true);


--
-- Name: club_custom_specialties_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_custom_specialties_id_seq', 1, true);


--
-- Name: club_disciplines_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_disciplines_id_seq', 1, true);


--
-- Name: club_facilities_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_facilities_id_seq', 1, true);


--
-- Name: club_managers_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_managers_id_seq', 1, true);


--
-- Name: club_open_slot_course_types_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_open_slot_course_types_id_seq', 1, true);


--
-- Name: club_open_slots_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_open_slots_id_seq', 1, true);


--
-- Name: club_payroll_snapshots_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_payroll_snapshots_id_seq', 1, true);


--
-- Name: club_settings_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_settings_id_seq', 1, true);


--
-- Name: club_students_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_students_id_seq', 1, true);


--
-- Name: club_teachers_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_teachers_id_seq', 1, true);


--
-- Name: club_user_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.club_user_id_seq', 1, true);


--
-- Name: clubs_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.clubs_id_seq', 1, true);


--
-- Name: course_assignments_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.course_assignments_id_seq', 1, true);


--
-- Name: course_slots_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.course_slots_id_seq', 1, true);


--
-- Name: course_types_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.course_types_id_seq', 1, true);


--
-- Name: disciplines_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.disciplines_id_seq', 1, true);


--
-- Name: facilities_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.facilities_id_seq', 1, true);


--
-- Name: failed_jobs_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.failed_jobs_id_seq', 1, true);


--
-- Name: google_calendar_tokens_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.google_calendar_tokens_id_seq', 1, true);


--
-- Name: invoices_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.invoices_id_seq', 1, true);


--
-- Name: jobs_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.jobs_id_seq', 1, true);


--
-- Name: lesson_action_logs_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.lesson_action_logs_id_seq', 1, true);


--
-- Name: lesson_movement_histories_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.lesson_movement_histories_id_seq', 1, true);


--
-- Name: lesson_recurring_slots_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.lesson_recurring_slots_id_seq', 1, true);


--
-- Name: lesson_replacements_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.lesson_replacements_id_seq', 1, true);


--
-- Name: lesson_student_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.lesson_student_id_seq', 1, true);


--
-- Name: lessons_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.lessons_id_seq', 1, true);


--
-- Name: locations_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.locations_id_seq', 1, true);


--
-- Name: login_attempts_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.login_attempts_id_seq', 1, true);


--
-- Name: migrations_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.migrations_id_seq', 158, true);


--
-- Name: notifications_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.notifications_id_seq', 1, true);


--
-- Name: payments_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.payments_id_seq', 1, true);


--
-- Name: payouts_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.payouts_id_seq', 1, true);


--
-- Name: personal_access_tokens_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.personal_access_tokens_id_seq', 1, true);


--
-- Name: product_categories_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.product_categories_id_seq', 1, true);


--
-- Name: products_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.products_id_seq', 1, true);


--
-- Name: profiles_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.profiles_id_seq', 1, true);


--
-- Name: recurring_slot_subscriptions_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.recurring_slot_subscriptions_id_seq', 1, true);


--
-- Name: recurring_slots_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.recurring_slots_id_seq', 1, true);


--
-- Name: skills_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.skills_id_seq', 1, true);


--
-- Name: social_posts_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.social_posts_id_seq', 1, true);


--
-- Name: student_disciplines_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.student_disciplines_id_seq', 1, true);


--
-- Name: student_family_links_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.student_family_links_id_seq', 1, true);


--
-- Name: student_medical_documents_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.student_medical_documents_id_seq', 1, true);


--
-- Name: student_preferences_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.student_preferences_id_seq', 1, true);


--
-- Name: students_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.students_id_seq', 1, true);


--
-- Name: subscription_course_types_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.subscription_course_types_id_seq', 1, true);


--
-- Name: subscription_instance_students_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.subscription_instance_students_id_seq', 1, true);


--
-- Name: subscription_instances_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.subscription_instances_id_seq', 1, true);


--
-- Name: subscription_lessons_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.subscription_lessons_id_seq', 1, true);


--
-- Name: subscription_rebalances_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.subscription_rebalances_id_seq', 1, true);


--
-- Name: subscription_recurring_slots_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.subscription_recurring_slots_id_seq', 1, true);


--
-- Name: subscription_template_course_types_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.subscription_template_course_types_id_seq', 1, true);


--
-- Name: subscription_templates_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.subscription_templates_id_seq', 1, true);


--
-- Name: subscriptions_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.subscriptions_id_seq', 1, true);


--
-- Name: teacher_certifications_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.teacher_certifications_id_seq', 1, true);


--
-- Name: teacher_contracts_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.teacher_contracts_id_seq', 1, true);


--
-- Name: teacher_disciplines_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.teacher_disciplines_id_seq', 1, true);


--
-- Name: teacher_skills_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.teacher_skills_id_seq', 1, true);


--
-- Name: teachers_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.teachers_id_seq', 1, true);


--
-- Name: time_blocks_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.time_blocks_id_seq', 1, true);


--
-- Name: transaction_items_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.transaction_items_id_seq', 1, true);


--
-- Name: transactions_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.transactions_id_seq', 1, true);


--
-- Name: trusted_devices_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.trusted_devices_id_seq', 1, true);


--
-- Name: users_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.users_id_seq', 1, true);


--
-- Name: volunteer_expense_limits_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.volunteer_expense_limits_id_seq', 1, true);


--
-- Name: volunteer_letter_sends_id_seq; Type: SEQUENCE SET; Schema: public; Owner: -
--

SELECT pg_catalog.setval('public.volunteer_letter_sends_id_seq', 1, true);


--
-- Name: activity_types idx_16694_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.activity_types
    ADD CONSTRAINT idx_16694_primary PRIMARY KEY (id);


--
-- Name: app_settings idx_16703_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.app_settings
    ADD CONSTRAINT idx_16703_primary PRIMARY KEY (id);


--
-- Name: audit_logs idx_16716_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audit_logs
    ADD CONSTRAINT idx_16716_primary PRIMARY KEY (id);


--
-- Name: availabilities idx_16723_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.availabilities
    ADD CONSTRAINT idx_16723_primary PRIMARY KEY (id);


--
-- Name: bookings idx_16731_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bookings
    ADD CONSTRAINT idx_16731_primary PRIMARY KEY (id);


--
-- Name: cache idx_16739_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache
    ADD CONSTRAINT idx_16739_primary PRIMARY KEY (key);


--
-- Name: cache_locks idx_16744_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cache_locks
    ADD CONSTRAINT idx_16744_primary PRIMARY KEY (key);


--
-- Name: cash_registers idx_16750_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cash_registers
    ADD CONSTRAINT idx_16750_primary PRIMARY KEY (id);


--
-- Name: certifications idx_16759_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.certifications
    ADD CONSTRAINT idx_16759_primary PRIMARY KEY (id);


--
-- Name: club_activity_types idx_16768_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_activity_types
    ADD CONSTRAINT idx_16768_primary PRIMARY KEY (id);


--
-- Name: club_closure_days idx_16773_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_closure_days
    ADD CONSTRAINT idx_16773_primary PRIMARY KEY (id);


--
-- Name: club_closure_requests idx_16780_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_closure_requests
    ADD CONSTRAINT idx_16780_primary PRIMARY KEY (id);


--
-- Name: club_communication_logs idx_16787_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_communication_logs
    ADD CONSTRAINT idx_16787_primary PRIMARY KEY (id);


--
-- Name: club_custom_specialties idx_16798_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_custom_specialties
    ADD CONSTRAINT idx_16798_primary PRIMARY KEY (id);


--
-- Name: club_disciplines idx_16810_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_disciplines
    ADD CONSTRAINT idx_16810_primary PRIMARY KEY (id);


--
-- Name: club_facilities idx_16815_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_facilities
    ADD CONSTRAINT idx_16815_primary PRIMARY KEY (id);


--
-- Name: club_managers idx_16826_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_managers
    ADD CONSTRAINT idx_16826_primary PRIMARY KEY (id);


--
-- Name: club_open_slot_course_types idx_16832_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_open_slot_course_types
    ADD CONSTRAINT idx_16832_primary PRIMARY KEY (id);


--
-- Name: club_open_slots idx_16837_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_open_slots
    ADD CONSTRAINT idx_16837_primary PRIMARY KEY (id);


--
-- Name: club_payroll_snapshots idx_16847_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_payroll_snapshots
    ADD CONSTRAINT idx_16847_primary PRIMARY KEY (id);


--
-- Name: club_settings idx_16859_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_settings
    ADD CONSTRAINT idx_16859_primary PRIMARY KEY (id);


--
-- Name: club_students idx_16868_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_students
    ADD CONSTRAINT idx_16868_primary PRIMARY KEY (id);


--
-- Name: club_teachers idx_16879_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_teachers
    ADD CONSTRAINT idx_16879_primary PRIMARY KEY (id);


--
-- Name: club_user idx_16889_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_user
    ADD CONSTRAINT idx_16889_primary PRIMARY KEY (id);


--
-- Name: clubs idx_16897_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.clubs
    ADD CONSTRAINT idx_16897_primary PRIMARY KEY (id);


--
-- Name: course_assignments idx_16914_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.course_assignments
    ADD CONSTRAINT idx_16914_primary PRIMARY KEY (id);


--
-- Name: course_slots idx_16922_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.course_slots
    ADD CONSTRAINT idx_16922_primary PRIMARY KEY (id);


--
-- Name: course_types idx_16932_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.course_types
    ADD CONSTRAINT idx_16932_primary PRIMARY KEY (id);


--
-- Name: disciplines idx_16941_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.disciplines
    ADD CONSTRAINT idx_16941_primary PRIMARY KEY (id);


--
-- Name: facilities idx_16952_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.facilities
    ADD CONSTRAINT idx_16952_primary PRIMARY KEY (id);


--
-- Name: failed_jobs idx_16962_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT idx_16962_primary PRIMARY KEY (id);


--
-- Name: google_calendar_tokens idx_16970_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.google_calendar_tokens
    ADD CONSTRAINT idx_16970_primary PRIMARY KEY (id);


--
-- Name: invoices idx_16977_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoices
    ADD CONSTRAINT idx_16977_primary PRIMARY KEY (id);


--
-- Name: job_batches idx_16981_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.job_batches
    ADD CONSTRAINT idx_16981_primary PRIMARY KEY (id);


--
-- Name: jobs idx_16987_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jobs
    ADD CONSTRAINT idx_16987_primary PRIMARY KEY (id);


--
-- Name: lesson_action_logs idx_16994_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_action_logs
    ADD CONSTRAINT idx_16994_primary PRIMARY KEY (id);


--
-- Name: lesson_movement_histories idx_17001_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_movement_histories
    ADD CONSTRAINT idx_17001_primary PRIMARY KEY (id);


--
-- Name: lesson_recurring_slots idx_17009_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_recurring_slots
    ADD CONSTRAINT idx_17009_primary PRIMARY KEY (id);


--
-- Name: lesson_replacements idx_17015_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_replacements
    ADD CONSTRAINT idx_17015_primary PRIMARY KEY (id);


--
-- Name: lesson_student idx_17024_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_student
    ADD CONSTRAINT idx_17024_primary PRIMARY KEY (id);


--
-- Name: lessons idx_17032_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lessons
    ADD CONSTRAINT idx_17032_primary PRIMARY KEY (id);


--
-- Name: locations idx_17044_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.locations
    ADD CONSTRAINT idx_17044_primary PRIMARY KEY (id);


--
-- Name: login_attempts idx_17051_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.login_attempts
    ADD CONSTRAINT idx_17051_primary PRIMARY KEY (id);


--
-- Name: migrations idx_17059_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT idx_17059_primary PRIMARY KEY (id);


--
-- Name: notifications idx_17064_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notifications
    ADD CONSTRAINT idx_17064_primary PRIMARY KEY (id);


--
-- Name: password_reset_tokens idx_17071_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT idx_17071_primary PRIMARY KEY (email);


--
-- Name: payments idx_17077_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT idx_17077_primary PRIMARY KEY (id);


--
-- Name: payouts idx_17086_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payouts
    ADD CONSTRAINT idx_17086_primary PRIMARY KEY (id);


--
-- Name: personal_access_tokens idx_17091_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT idx_17091_primary PRIMARY KEY (id);


--
-- Name: product_categories idx_17098_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.product_categories
    ADD CONSTRAINT idx_17098_primary PRIMARY KEY (id);


--
-- Name: products idx_17107_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT idx_17107_primary PRIMARY KEY (id);


--
-- Name: profiles idx_17117_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.profiles
    ADD CONSTRAINT idx_17117_primary PRIMARY KEY (id);


--
-- Name: recurring_slot_subscriptions idx_17125_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recurring_slot_subscriptions
    ADD CONSTRAINT idx_17125_primary PRIMARY KEY (id);


--
-- Name: recurring_slots idx_17131_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recurring_slots
    ADD CONSTRAINT idx_17131_primary PRIMARY KEY (id);


--
-- Name: sessions idx_17138_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT idx_17138_primary PRIMARY KEY (id);


--
-- Name: skills idx_17144_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.skills
    ADD CONSTRAINT idx_17144_primary PRIMARY KEY (id);


--
-- Name: social_posts idx_17153_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.social_posts
    ADD CONSTRAINT idx_17153_primary PRIMARY KEY (id);


--
-- Name: student_disciplines idx_17162_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_disciplines
    ADD CONSTRAINT idx_17162_primary PRIMARY KEY (id);


--
-- Name: student_family_links idx_17167_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_family_links
    ADD CONSTRAINT idx_17167_primary PRIMARY KEY (id);


--
-- Name: student_medical_documents idx_17172_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_medical_documents
    ADD CONSTRAINT idx_17172_primary PRIMARY KEY (id);


--
-- Name: student_preferences idx_17180_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_preferences
    ADD CONSTRAINT idx_17180_primary PRIMARY KEY (id);


--
-- Name: students idx_17190_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.students
    ADD CONSTRAINT idx_17190_primary PRIMARY KEY (id);


--
-- Name: subscription_course_types idx_17200_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_course_types
    ADD CONSTRAINT idx_17200_primary PRIMARY KEY (id);


--
-- Name: subscription_instance_students idx_17205_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_instance_students
    ADD CONSTRAINT idx_17205_primary PRIMARY KEY (id);


--
-- Name: subscription_instances idx_17210_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_instances
    ADD CONSTRAINT idx_17210_primary PRIMARY KEY (id);


--
-- Name: subscription_lessons idx_17219_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_lessons
    ADD CONSTRAINT idx_17219_primary PRIMARY KEY (id);


--
-- Name: subscription_rebalances idx_17224_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_rebalances
    ADD CONSTRAINT idx_17224_primary PRIMARY KEY (id);


--
-- Name: subscription_recurring_slots idx_17231_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_recurring_slots
    ADD CONSTRAINT idx_17231_primary PRIMARY KEY (id);


--
-- Name: subscription_template_course_types idx_17240_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_template_course_types
    ADD CONSTRAINT idx_17240_primary PRIMARY KEY (id);


--
-- Name: subscription_templates idx_17245_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_templates
    ADD CONSTRAINT idx_17245_primary PRIMARY KEY (id);


--
-- Name: subscriptions idx_17257_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscriptions
    ADD CONSTRAINT idx_17257_primary PRIMARY KEY (id);


--
-- Name: teacher_certifications idx_17267_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_certifications
    ADD CONSTRAINT idx_17267_primary PRIMARY KEY (id);


--
-- Name: teacher_contracts idx_17277_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_contracts
    ADD CONSTRAINT idx_17277_primary PRIMARY KEY (id);


--
-- Name: teacher_disciplines idx_17288_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_disciplines
    ADD CONSTRAINT idx_17288_primary PRIMARY KEY (id);


--
-- Name: teacher_skills idx_17297_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_skills
    ADD CONSTRAINT idx_17297_primary PRIMARY KEY (id);


--
-- Name: teachers idx_17307_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teachers
    ADD CONSTRAINT idx_17307_primary PRIMARY KEY (id);


--
-- Name: time_blocks idx_17320_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.time_blocks
    ADD CONSTRAINT idx_17320_primary PRIMARY KEY (id);


--
-- Name: transaction_items idx_17325_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.transaction_items
    ADD CONSTRAINT idx_17325_primary PRIMARY KEY (id);


--
-- Name: transactions idx_17331_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT idx_17331_primary PRIMARY KEY (id);


--
-- Name: trusted_devices idx_17338_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.trusted_devices
    ADD CONSTRAINT idx_17338_primary PRIMARY KEY (id);


--
-- Name: users idx_17345_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT idx_17345_primary PRIMARY KEY (id);


--
-- Name: volunteer_expense_limits idx_17355_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.volunteer_expense_limits
    ADD CONSTRAINT idx_17355_primary PRIMARY KEY (id);


--
-- Name: volunteer_letter_sends idx_17360_primary; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.volunteer_letter_sends
    ADD CONSTRAINT idx_17360_primary PRIMARY KEY (id);


--
-- Name: activity_types_slug_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX activity_types_slug_is_active_index ON public.activity_types USING btree (slug, is_active);


--
-- Name: activity_types_slug_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX activity_types_slug_unique ON public.activity_types USING btree (slug);


--
-- Name: app_settings_group_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX app_settings_group_index ON public.app_settings USING btree ("group");


--
-- Name: app_settings_key_group_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX app_settings_key_group_unique ON public.app_settings USING btree (key, "group");


--
-- Name: app_settings_key_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX app_settings_key_index ON public.app_settings USING btree (key);


--
-- Name: audit_logs_action_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX audit_logs_action_index ON public.audit_logs USING btree (action);


--
-- Name: audit_logs_model_type_model_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX audit_logs_model_type_model_id_index ON public.audit_logs USING btree (model_type, model_id);


--
-- Name: audit_logs_user_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX audit_logs_user_id_created_at_index ON public.audit_logs USING btree (user_id, created_at);


--
-- Name: availabilities_location_id_start_time_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX availabilities_location_id_start_time_index ON public.availabilities USING btree (location_id, start_time);


--
-- Name: availabilities_teacher_id_start_time_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX availabilities_teacher_id_start_time_index ON public.availabilities USING btree (teacher_id, start_time);


--
-- Name: bookings_lesson_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX bookings_lesson_id_status_index ON public.bookings USING btree (lesson_id, status);


--
-- Name: bookings_student_id_lesson_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX bookings_student_id_lesson_id_unique ON public.bookings USING btree (student_id, lesson_id);


--
-- Name: bookings_student_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX bookings_student_id_status_index ON public.bookings USING btree (student_id, status);


--
-- Name: cash_registers_club_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX cash_registers_club_id_is_active_index ON public.cash_registers USING btree (club_id, is_active);


--
-- Name: certifications_activity_type_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX certifications_activity_type_id_is_active_index ON public.certifications USING btree (activity_type_id, is_active);


--
-- Name: certifications_category_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX certifications_category_is_active_index ON public.certifications USING btree (category, is_active);


--
-- Name: certifications_issuing_authority_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX certifications_issuing_authority_is_active_index ON public.certifications USING btree (issuing_authority, is_active);


--
-- Name: club_activity_types_activity_type_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_activity_types_activity_type_id_foreign ON public.club_activity_types USING btree (activity_type_id);


--
-- Name: club_activity_types_club_id_activity_type_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX club_activity_types_club_id_activity_type_id_unique ON public.club_activity_types USING btree (club_id, activity_type_id);


--
-- Name: club_closure_days_closed_by_user_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_closure_days_closed_by_user_id_foreign ON public.club_closure_days USING btree (closed_by_user_id);


--
-- Name: club_closure_days_club_id_closed_on_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX club_closure_days_club_id_closed_on_unique ON public.club_closure_days USING btree (club_id, closed_on);


--
-- Name: club_closure_requests_club_id_closed_on_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_closure_requests_club_id_closed_on_index ON public.club_closure_requests USING btree (club_id, closed_on);


--
-- Name: club_closure_requests_club_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_closure_requests_club_id_created_at_index ON public.club_closure_requests USING btree (club_id, created_at);


--
-- Name: club_closure_requests_user_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_closure_requests_user_id_created_at_index ON public.club_closure_requests USING btree (user_id, created_at);


--
-- Name: club_communication_logs_club_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_communication_logs_club_id_created_at_index ON public.club_communication_logs USING btree (club_id, created_at);


--
-- Name: club_communication_logs_sent_by_user_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_communication_logs_sent_by_user_id_foreign ON public.club_communication_logs USING btree (sent_by_user_id);


--
-- Name: club_custom_specialties_activity_type_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_custom_specialties_activity_type_id_foreign ON public.club_custom_specialties USING btree (activity_type_id);


--
-- Name: club_custom_specialties_club_id_activity_type_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_custom_specialties_club_id_activity_type_id_index ON public.club_custom_specialties USING btree (club_id, activity_type_id);


--
-- Name: club_disciplines_club_id_discipline_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX club_disciplines_club_id_discipline_id_unique ON public.club_disciplines USING btree (club_id, discipline_id);


--
-- Name: club_disciplines_discipline_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_disciplines_discipline_id_foreign ON public.club_disciplines USING btree (discipline_id);


--
-- Name: club_facilities_club_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_facilities_club_id_is_active_index ON public.club_facilities USING btree (club_id, is_active);


--
-- Name: club_facilities_type_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_facilities_type_is_active_index ON public.club_facilities USING btree (type, is_active);


--
-- Name: club_managers_club_id_user_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX club_managers_club_id_user_id_unique ON public.club_managers USING btree (club_id, user_id);


--
-- Name: club_managers_user_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_managers_user_id_foreign ON public.club_managers USING btree (user_id);


--
-- Name: club_open_slot_course_types_course_type_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_open_slot_course_types_course_type_id_foreign ON public.club_open_slot_course_types USING btree (course_type_id);


--
-- Name: club_open_slots_club_id_day_of_week_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_open_slots_club_id_day_of_week_index ON public.club_open_slots USING btree (club_id, day_of_week);


--
-- Name: club_payroll_snapshots_club_id_year_month_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_payroll_snapshots_club_id_year_month_index ON public.club_payroll_snapshots USING btree (club_id, year, month);


--
-- Name: club_payroll_snapshots_current_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX club_payroll_snapshots_current_unique ON public.club_payroll_snapshots USING btree (club_id, year, month, is_current);


--
-- Name: club_payroll_snapshots_revoked_by_user_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_payroll_snapshots_revoked_by_user_id_foreign ON public.club_payroll_snapshots USING btree (revoked_by_user_id);


--
-- Name: club_payroll_snapshots_validated_by_user_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_payroll_snapshots_validated_by_user_id_foreign ON public.club_payroll_snapshots USING btree (validated_by_user_id);


--
-- Name: club_settings_club_id_feature_category_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_settings_club_id_feature_category_index ON public.club_settings USING btree (club_id, feature_category);


--
-- Name: club_settings_club_id_feature_key_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX club_settings_club_id_feature_key_unique ON public.club_settings USING btree (club_id, feature_key);


--
-- Name: club_settings_feature_category_is_enabled_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_settings_feature_category_is_enabled_index ON public.club_settings USING btree (feature_category, is_enabled);


--
-- Name: club_settings_feature_key_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_settings_feature_key_index ON public.club_settings USING btree (feature_key);


--
-- Name: club_students_club_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_students_club_id_is_active_index ON public.club_students USING btree (club_id, is_active);


--
-- Name: club_students_club_id_student_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX club_students_club_id_student_id_unique ON public.club_students USING btree (club_id, student_id);


--
-- Name: club_students_student_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_students_student_id_is_active_index ON public.club_students USING btree (student_id, is_active);


--
-- Name: club_teachers_club_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_teachers_club_id_is_active_index ON public.club_teachers USING btree (club_id, is_active);


--
-- Name: club_teachers_club_id_teacher_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX club_teachers_club_id_teacher_id_unique ON public.club_teachers USING btree (club_id, teacher_id);


--
-- Name: club_teachers_teacher_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_teachers_teacher_id_is_active_index ON public.club_teachers USING btree (teacher_id, is_active);


--
-- Name: club_user_club_id_role_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_user_club_id_role_index ON public.club_user USING btree (club_id, role);


--
-- Name: club_user_club_id_user_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX club_user_club_id_user_id_unique ON public.club_user USING btree (club_id, user_id);


--
-- Name: club_user_user_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX club_user_user_id_foreign ON public.club_user USING btree (user_id);


--
-- Name: clubs_activity_type_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX clubs_activity_type_id_foreign ON public.clubs USING btree (activity_type_id);


--
-- Name: clubs_city_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX clubs_city_is_active_index ON public.clubs USING btree (city, is_active);


--
-- Name: clubs_email_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX clubs_email_unique ON public.clubs USING btree (email);


--
-- Name: clubs_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX clubs_is_active_index ON public.clubs USING btree (is_active);


--
-- Name: clubs_qr_code_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX clubs_qr_code_unique ON public.clubs USING btree (qr_code);


--
-- Name: course_assignments_assignment_date_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX course_assignments_assignment_date_status_index ON public.course_assignments USING btree (assignment_date, status);


--
-- Name: course_assignments_contract_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX course_assignments_contract_id_status_index ON public.course_assignments USING btree (contract_id, status);


--
-- Name: course_assignments_course_slot_id_assignment_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX course_assignments_course_slot_id_assignment_date_index ON public.course_assignments USING btree (course_slot_id, assignment_date);


--
-- Name: course_assignments_teacher_id_assignment_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX course_assignments_teacher_id_assignment_date_index ON public.course_assignments USING btree (teacher_id, assignment_date);


--
-- Name: course_slots_club_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX course_slots_club_id_is_active_index ON public.course_slots USING btree (club_id, is_active);


--
-- Name: course_slots_course_type_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX course_slots_course_type_id_is_active_index ON public.course_slots USING btree (course_type_id, is_active);


--
-- Name: course_slots_day_of_week_start_time_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX course_slots_day_of_week_start_time_is_active_index ON public.course_slots USING btree (day_of_week, start_time, is_active);


--
-- Name: course_slots_facility_id_day_of_week_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX course_slots_facility_id_day_of_week_index ON public.course_slots USING btree (facility_id, day_of_week);


--
-- Name: course_types_club_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX course_types_club_id_index ON public.course_types USING btree (club_id);


--
-- Name: course_types_discipline_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX course_types_discipline_id_is_active_index ON public.course_types USING btree (discipline_id, is_active);


--
-- Name: course_types_is_individual_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX course_types_is_individual_index ON public.course_types USING btree (is_individual);


--
-- Name: disciplines_activity_type_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX disciplines_activity_type_id_is_active_index ON public.disciplines USING btree (activity_type_id, is_active);


--
-- Name: disciplines_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX disciplines_is_active_index ON public.disciplines USING btree (is_active);


--
-- Name: disciplines_slug_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX disciplines_slug_is_active_index ON public.disciplines USING btree (slug, is_active);


--
-- Name: disciplines_slug_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX disciplines_slug_unique ON public.disciplines USING btree (slug);


--
-- Name: facilities_activity_type_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX facilities_activity_type_id_is_active_index ON public.facilities USING btree (activity_type_id, is_active);


--
-- Name: facilities_type_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX facilities_type_is_active_index ON public.facilities USING btree (type, is_active);


--
-- Name: failed_jobs_uuid_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX failed_jobs_uuid_unique ON public.failed_jobs USING btree (uuid);


--
-- Name: google_calendar_tokens_user_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX google_calendar_tokens_user_id_unique ON public.google_calendar_tokens USING btree (user_id);


--
-- Name: idx_linked_student; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_linked_student ON public.student_family_links USING btree (linked_student_id);


--
-- Name: idx_primary_student; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_primary_student ON public.student_family_links USING btree (primary_student_id);


--
-- Name: jobs_queue_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);


--
-- Name: lesson_action_logs_club_id_action_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_action_logs_club_id_action_index ON public.lesson_action_logs USING btree (club_id, action);


--
-- Name: lesson_action_logs_club_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_action_logs_club_id_created_at_index ON public.lesson_action_logs USING btree (club_id, created_at);


--
-- Name: lesson_action_logs_club_id_old_teacher_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_action_logs_club_id_old_teacher_id_index ON public.lesson_action_logs USING btree (club_id, old_teacher_id);


--
-- Name: lesson_action_logs_club_id_student_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_action_logs_club_id_student_id_index ON public.lesson_action_logs USING btree (club_id, student_id);


--
-- Name: lesson_action_logs_club_id_subscription_instance_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_action_logs_club_id_subscription_instance_id_index ON public.lesson_action_logs USING btree (club_id, subscription_instance_id);


--
-- Name: lesson_action_logs_club_id_teacher_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_action_logs_club_id_teacher_id_index ON public.lesson_action_logs USING btree (club_id, teacher_id);


--
-- Name: lesson_action_logs_lesson_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_action_logs_lesson_id_foreign ON public.lesson_action_logs USING btree (lesson_id);


--
-- Name: lesson_action_logs_performed_by_user_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_action_logs_performed_by_user_id_foreign ON public.lesson_action_logs USING btree (performed_by_user_id);


--
-- Name: lesson_action_logs_student_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_action_logs_student_id_foreign ON public.lesson_action_logs USING btree (student_id);


--
-- Name: lesson_action_logs_subscription_instance_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_action_logs_subscription_instance_id_foreign ON public.lesson_action_logs USING btree (subscription_instance_id);


--
-- Name: lesson_movement_histories_cascade_from_lesson_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_movement_histories_cascade_from_lesson_id_foreign ON public.lesson_movement_histories USING btree (cascade_from_lesson_id);


--
-- Name: lesson_movement_histories_club_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_movement_histories_club_id_created_at_index ON public.lesson_movement_histories USING btree (club_id, created_at);


--
-- Name: lesson_movement_histories_event_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_movement_histories_event_created_at_index ON public.lesson_movement_histories USING btree (event, created_at);


--
-- Name: lesson_movement_histories_lesson_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_movement_histories_lesson_id_created_at_index ON public.lesson_movement_histories USING btree (lesson_id, created_at);


--
-- Name: lesson_movement_histories_new_teacher_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_movement_histories_new_teacher_id_created_at_index ON public.lesson_movement_histories USING btree (new_teacher_id, created_at);


--
-- Name: lesson_movement_histories_old_teacher_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_movement_histories_old_teacher_id_created_at_index ON public.lesson_movement_histories USING btree (old_teacher_id, created_at);


--
-- Name: lesson_movement_histories_performed_by_user_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_movement_histories_performed_by_user_id_foreign ON public.lesson_movement_histories USING btree (performed_by_user_id);


--
-- Name: lesson_movement_histories_student_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_movement_histories_student_id_foreign ON public.lesson_movement_histories USING btree (student_id);


--
-- Name: lesson_recurring_slots_slot_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_recurring_slots_slot_idx ON public.lesson_recurring_slots USING btree (recurring_slot_id);


--
-- Name: lesson_recurring_slots_subscription_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_recurring_slots_subscription_idx ON public.lesson_recurring_slots USING btree (subscription_instance_id);


--
-- Name: lesson_replacements_lesson_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_replacements_lesson_id_index ON public.lesson_replacements USING btree (lesson_id);


--
-- Name: lesson_replacements_original_teacher_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_replacements_original_teacher_id_index ON public.lesson_replacements USING btree (original_teacher_id);


--
-- Name: lesson_replacements_replacement_teacher_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_replacements_replacement_teacher_id_index ON public.lesson_replacements USING btree (replacement_teacher_id);


--
-- Name: lesson_replacements_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_replacements_status_index ON public.lesson_replacements USING btree (status);


--
-- Name: lesson_student_lesson_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_student_lesson_id_status_index ON public.lesson_student USING btree (lesson_id, status);


--
-- Name: lesson_student_lesson_id_student_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX lesson_student_lesson_id_student_id_unique ON public.lesson_student USING btree (lesson_id, student_id);


--
-- Name: lesson_student_student_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lesson_student_student_id_status_index ON public.lesson_student USING btree (student_id, status);


--
-- Name: lessons_cancellation_certificate_submitted_by_student_id_foreig; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_cancellation_certificate_submitted_by_student_id_foreig ON public.lessons USING btree (cancellation_certificate_submitted_by_student_id);


--
-- Name: lessons_cancelled_by_user_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_cancelled_by_user_id_foreign ON public.lessons USING btree (cancelled_by_user_id);


--
-- Name: lessons_club_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_club_id_index ON public.lessons USING btree (club_id);


--
-- Name: lessons_club_id_start_time_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_club_id_start_time_index ON public.lessons USING btree (club_id, start_time);


--
-- Name: lessons_commission_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_commission_index ON public.lessons USING btree (teacher_id, date_paiement, est_legacy);


--
-- Name: lessons_course_type_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_course_type_id_foreign ON public.lessons USING btree (course_type_id);


--
-- Name: lessons_location_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_location_id_foreign ON public.lessons USING btree (location_id);


--
-- Name: lessons_payment_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_payment_date_index ON public.lessons USING btree (date_paiement, status);


--
-- Name: lessons_payment_status_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_payment_status_idx ON public.lessons USING btree (payment_status);


--
-- Name: lessons_start_time_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_start_time_idx ON public.lessons USING btree (start_time);


--
-- Name: lessons_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_status_index ON public.lessons USING btree (status);


--
-- Name: lessons_status_start_time_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_status_start_time_idx ON public.lessons USING btree (status, start_time);


--
-- Name: lessons_student_id_start_time_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_student_id_start_time_index ON public.lessons USING btree (student_id, start_time);


--
-- Name: lessons_student_status_start_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_student_status_start_idx ON public.lessons USING btree (student_id, status, start_time);


--
-- Name: lessons_teacher_id_start_time_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_teacher_id_start_time_index ON public.lessons USING btree (teacher_id, start_time);


--
-- Name: lessons_teacher_status_start_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX lessons_teacher_status_start_idx ON public.lessons USING btree (teacher_id, status, start_time);


--
-- Name: login_attempts_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX login_attempts_created_at_index ON public.login_attempts USING btree (created_at);


--
-- Name: login_attempts_email_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX login_attempts_email_created_at_index ON public.login_attempts USING btree (email, created_at);


--
-- Name: login_attempts_ip_address_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX login_attempts_ip_address_created_at_index ON public.login_attempts USING btree (ip_address, created_at);


--
-- Name: login_attempts_user_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX login_attempts_user_id_created_at_index ON public.login_attempts USING btree (user_id, created_at);


--
-- Name: notifications_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notifications_created_at_index ON public.notifications USING btree (created_at);


--
-- Name: notifications_user_id_read_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX notifications_user_id_read_index ON public.notifications USING btree (user_id, read);


--
-- Name: payments_lesson_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX payments_lesson_id_foreign ON public.payments USING btree (lesson_id);


--
-- Name: payments_student_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX payments_student_id_foreign ON public.payments USING btree (student_id);


--
-- Name: personal_access_tokens_expires_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX personal_access_tokens_expires_at_index ON public.personal_access_tokens USING btree (expires_at);


--
-- Name: personal_access_tokens_token_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX personal_access_tokens_token_unique ON public.personal_access_tokens USING btree (token);


--
-- Name: personal_access_tokens_tokenable_type_tokenable_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index ON public.personal_access_tokens USING btree (tokenable_type, tokenable_id);


--
-- Name: product_categories_slug_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX product_categories_slug_is_active_index ON public.product_categories USING btree (slug, is_active);


--
-- Name: product_categories_slug_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX product_categories_slug_unique ON public.product_categories USING btree (slug);


--
-- Name: products_barcode_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX products_barcode_index ON public.products USING btree (barcode);


--
-- Name: products_category_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX products_category_id_is_active_index ON public.products USING btree (category_id, is_active);


--
-- Name: products_club_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX products_club_id_is_active_index ON public.products USING btree (club_id, is_active);


--
-- Name: products_sku_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX products_sku_index ON public.products USING btree (sku);


--
-- Name: profiles_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX profiles_user_id_index ON public.profiles USING btree (user_id);


--
-- Name: recurring_slot_subscriptions_dates_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX recurring_slot_subscriptions_dates_idx ON public.recurring_slot_subscriptions USING btree (start_date, end_date);


--
-- Name: recurring_slot_subscriptions_slot_status_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX recurring_slot_subscriptions_slot_status_idx ON public.recurring_slot_subscriptions USING btree (recurring_slot_id, status);


--
-- Name: recurring_slot_subscriptions_sub_status_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX recurring_slot_subscriptions_sub_status_idx ON public.recurring_slot_subscriptions USING btree (subscription_instance_id, status);


--
-- Name: recurring_slots_club_status_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX recurring_slots_club_status_idx ON public.recurring_slots USING btree (club_id, status);


--
-- Name: recurring_slots_course_type_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX recurring_slots_course_type_id_foreign ON public.recurring_slots USING btree (course_type_id);


--
-- Name: recurring_slots_reference_start_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX recurring_slots_reference_start_idx ON public.recurring_slots USING btree (reference_start_time);


--
-- Name: recurring_slots_schedule_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX recurring_slots_schedule_idx ON public.subscription_recurring_slots USING btree (day_of_week, start_time, end_time, status);


--
-- Name: recurring_slots_student_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX recurring_slots_student_idx ON public.subscription_recurring_slots USING btree (student_id, status);


--
-- Name: recurring_slots_student_status_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX recurring_slots_student_status_idx ON public.recurring_slots USING btree (student_id, status);


--
-- Name: recurring_slots_subscription_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX recurring_slots_subscription_idx ON public.subscription_recurring_slots USING btree (subscription_instance_id, status);


--
-- Name: recurring_slots_teacher_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX recurring_slots_teacher_idx ON public.subscription_recurring_slots USING btree (teacher_id, status);


--
-- Name: recurring_slots_teacher_status_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX recurring_slots_teacher_status_idx ON public.recurring_slots USING btree (teacher_id, status);


--
-- Name: sessions_last_activity_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);


--
-- Name: sessions_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);


--
-- Name: skills_activity_type_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX skills_activity_type_id_is_active_index ON public.skills USING btree (activity_type_id, is_active);


--
-- Name: skills_category_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX skills_category_is_active_index ON public.skills USING btree (category, is_active);


--
-- Name: slot_course_type_idx; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX slot_course_type_idx ON public.club_open_slot_course_types USING btree (club_open_slot_id, course_type_id);


--
-- Name: slot_course_type_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX slot_course_type_unique ON public.club_open_slot_course_types USING btree (club_open_slot_id, course_type_id);


--
-- Name: social_posts_club_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX social_posts_club_id_foreign ON public.social_posts USING btree (club_id);


--
-- Name: student_disciplines_discipline_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX student_disciplines_discipline_id_foreign ON public.student_disciplines USING btree (discipline_id);


--
-- Name: student_disciplines_student_id_discipline_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX student_disciplines_student_id_discipline_id_unique ON public.student_disciplines USING btree (student_id, discipline_id);


--
-- Name: student_family_links_created_by_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX student_family_links_created_by_foreign ON public.student_family_links USING btree (created_by);


--
-- Name: student_medical_documents_student_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX student_medical_documents_student_id_foreign ON public.student_medical_documents USING btree (student_id);


--
-- Name: student_preferences_course_type_id_is_preferred_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX student_preferences_course_type_id_is_preferred_index ON public.student_preferences USING btree (course_type_id, is_preferred);


--
-- Name: student_preferences_discipline_id_is_preferred_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX student_preferences_discipline_id_is_preferred_index ON public.student_preferences USING btree (discipline_id, is_preferred);


--
-- Name: student_preferences_student_id_is_preferred_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX student_preferences_student_id_is_preferred_index ON public.student_preferences USING btree (student_id, is_preferred);


--
-- Name: student_prefs_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX student_prefs_unique ON public.student_preferences USING btree (student_id, discipline_id, course_type_id);


--
-- Name: students_club_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX students_club_id_index ON public.students USING btree (club_id);


--
-- Name: students_invite_code_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX students_invite_code_unique ON public.students USING btree (invite_code);


--
-- Name: students_linked_by_user_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX students_linked_by_user_id_foreign ON public.students USING btree (linked_by_user_id);


--
-- Name: students_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX students_user_id_index ON public.students USING btree (user_id);


--
-- Name: sub_instance_student_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX sub_instance_student_unique ON public.subscription_instance_students USING btree (subscription_instance_id, student_id);


--
-- Name: sub_instances_stripe_checkout_session_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX sub_instances_stripe_checkout_session_unique ON public.subscription_instances USING btree (stripe_checkout_session_id);


--
-- Name: sub_template_course_type_id_fk; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sub_template_course_type_id_fk ON public.subscription_template_course_types USING btree (course_type_id);


--
-- Name: sub_template_course_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX sub_template_course_unique ON public.subscription_template_course_types USING btree (subscription_template_id, course_type_id);


--
-- Name: sub_template_fk_v2; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX sub_template_fk_v2 ON public.subscriptions USING btree (subscription_template_id);


--
-- Name: subscription_course_types_discipline_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_course_types_discipline_id_foreign ON public.subscription_course_types USING btree (discipline_id);


--
-- Name: subscription_course_types_subscription_id_discipline_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX subscription_course_types_subscription_id_discipline_id_unique ON public.subscription_course_types USING btree (subscription_id, discipline_id);


--
-- Name: subscription_instance_students_student_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_instance_students_student_id_index ON public.subscription_instance_students USING btree (student_id);


--
-- Name: subscription_instance_students_subscription_instance_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_instance_students_subscription_instance_id_index ON public.subscription_instance_students USING btree (subscription_instance_id);


--
-- Name: subscription_instances_date_paiement_est_legacy_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_instances_date_paiement_est_legacy_index ON public.subscription_instances USING btree (date_paiement, est_legacy);


--
-- Name: subscription_instances_subscription_id_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_instances_subscription_id_status_index ON public.subscription_instances USING btree (subscription_id, status);


--
-- Name: subscription_instances_teacher_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_instances_teacher_id_index ON public.subscription_instances USING btree (teacher_id);


--
-- Name: subscription_lessons_lesson_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX subscription_lessons_lesson_id_unique ON public.subscription_lessons USING btree (lesson_id);


--
-- Name: subscription_lessons_subscription_instance_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_lessons_subscription_instance_id_foreign ON public.subscription_lessons USING btree (subscription_instance_id);


--
-- Name: subscription_rebalances_applied_by_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_rebalances_applied_by_foreign ON public.subscription_rebalances USING btree (applied_by);


--
-- Name: subscription_rebalances_club_id_created_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_rebalances_club_id_created_at_index ON public.subscription_rebalances USING btree (club_id, created_at);


--
-- Name: subscription_rebalances_reverted_by_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_rebalances_reverted_by_foreign ON public.subscription_rebalances USING btree (reverted_by);


--
-- Name: subscription_recurring_slots_open_slot_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_recurring_slots_open_slot_id_foreign ON public.subscription_recurring_slots USING btree (open_slot_id);


--
-- Name: subscription_templates_club_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscription_templates_club_id_is_active_index ON public.subscription_templates USING btree (club_id, is_active);


--
-- Name: subscription_templates_club_id_model_number_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX subscription_templates_club_id_model_number_unique ON public.subscription_templates USING btree (club_id, model_number);


--
-- Name: subscriptions_club_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX subscriptions_club_id_foreign ON public.subscriptions USING btree (club_id);


--
-- Name: subscriptions_subscription_number_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX subscriptions_subscription_number_unique ON public.subscriptions USING btree (subscription_number);


--
-- Name: teacher_certifications_certification_id_is_valid_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teacher_certifications_certification_id_is_valid_index ON public.teacher_certifications USING btree (certification_id, is_valid);


--
-- Name: teacher_certifications_expiry_date_renewal_required_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teacher_certifications_expiry_date_renewal_required_index ON public.teacher_certifications USING btree (expiry_date, renewal_required);


--
-- Name: teacher_certifications_is_verified_is_valid_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teacher_certifications_is_verified_is_valid_index ON public.teacher_certifications USING btree (is_verified, is_valid);


--
-- Name: teacher_certifications_teacher_id_certification_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX teacher_certifications_teacher_id_certification_id_unique ON public.teacher_certifications USING btree (teacher_id, certification_id);


--
-- Name: teacher_certifications_teacher_id_is_valid_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teacher_certifications_teacher_id_is_valid_index ON public.teacher_certifications USING btree (teacher_id, is_valid);


--
-- Name: teacher_certifications_verified_by_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teacher_certifications_verified_by_foreign ON public.teacher_certifications USING btree (verified_by);


--
-- Name: teacher_contracts_club_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teacher_contracts_club_id_is_active_index ON public.teacher_contracts USING btree (club_id, is_active);


--
-- Name: teacher_contracts_start_date_end_date_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teacher_contracts_start_date_end_date_index ON public.teacher_contracts USING btree (start_date, end_date);


--
-- Name: teacher_contracts_teacher_id_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teacher_contracts_teacher_id_is_active_index ON public.teacher_contracts USING btree (teacher_id, is_active);


--
-- Name: teacher_disciplines_discipline_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teacher_disciplines_discipline_id_index ON public.teacher_disciplines USING btree (discipline_id);


--
-- Name: teacher_disciplines_teacher_id_discipline_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX teacher_disciplines_teacher_id_discipline_id_unique ON public.teacher_disciplines USING btree (teacher_id, discipline_id);


--
-- Name: teacher_disciplines_teacher_id_is_primary_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teacher_disciplines_teacher_id_is_primary_index ON public.teacher_disciplines USING btree (teacher_id, is_primary);


--
-- Name: teacher_skills_is_verified_is_active_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teacher_skills_is_verified_is_active_index ON public.teacher_skills USING btree (is_verified, is_active);


--
-- Name: teacher_skills_skill_id_level_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teacher_skills_skill_id_level_index ON public.teacher_skills USING btree (skill_id, level);


--
-- Name: teacher_skills_teacher_id_level_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teacher_skills_teacher_id_level_index ON public.teacher_skills USING btree (teacher_id, level);


--
-- Name: teacher_skills_teacher_id_skill_id_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX teacher_skills_teacher_id_skill_id_unique ON public.teacher_skills USING btree (teacher_id, skill_id);


--
-- Name: teacher_skills_verified_by_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teacher_skills_verified_by_foreign ON public.teacher_skills USING btree (verified_by);


--
-- Name: teachers_club_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teachers_club_id_index ON public.teachers USING btree (club_id);


--
-- Name: teachers_is_available_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teachers_is_available_index ON public.teachers USING btree (is_available);


--
-- Name: teachers_rating_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teachers_rating_index ON public.teachers USING btree (rating);


--
-- Name: teachers_user_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX teachers_user_id_index ON public.teachers USING btree (user_id);


--
-- Name: transaction_items_product_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX transaction_items_product_id_foreign ON public.transaction_items USING btree (product_id);


--
-- Name: transaction_items_transaction_id_product_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX transaction_items_transaction_id_product_id_index ON public.transaction_items USING btree (transaction_id, product_id);


--
-- Name: transactions_cash_register_id_processed_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX transactions_cash_register_id_processed_at_index ON public.transactions USING btree (cash_register_id, processed_at);


--
-- Name: transactions_club_id_processed_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX transactions_club_id_processed_at_index ON public.transactions USING btree (club_id, processed_at);


--
-- Name: transactions_payment_method_processed_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX transactions_payment_method_processed_at_index ON public.transactions USING btree (payment_method, processed_at);


--
-- Name: transactions_type_processed_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX transactions_type_processed_at_index ON public.transactions USING btree (type, processed_at);


--
-- Name: transactions_user_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX transactions_user_id_foreign ON public.transactions USING btree (user_id);


--
-- Name: trusted_devices_token_hash_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX trusted_devices_token_hash_unique ON public.trusted_devices USING btree (token_hash);


--
-- Name: trusted_devices_user_id_expires_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX trusted_devices_user_id_expires_at_index ON public.trusted_devices USING btree (user_id, expires_at);


--
-- Name: unique_lesson_recurring_slot; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX unique_lesson_recurring_slot ON public.lesson_recurring_slots USING btree (lesson_id, recurring_slot_id);


--
-- Name: unique_recurring_slot_subscription; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX unique_recurring_slot_subscription ON public.recurring_slot_subscriptions USING btree (recurring_slot_id, subscription_instance_id);


--
-- Name: unique_student_link; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX unique_student_link ON public.student_family_links USING btree (primary_student_id, linked_student_id);


--
-- Name: users_email_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX users_email_unique ON public.users USING btree (email);


--
-- Name: users_household_root_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX users_household_root_id_foreign ON public.users USING btree (household_root_id);


--
-- Name: users_qr_code_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX users_qr_code_unique ON public.users USING btree (qr_code);


--
-- Name: volunteer_expense_limits_year_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX volunteer_expense_limits_year_index ON public.volunteer_expense_limits USING btree (year);


--
-- Name: volunteer_expense_limits_year_unique; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX volunteer_expense_limits_year_unique ON public.volunteer_expense_limits USING btree (year);


--
-- Name: volunteer_letter_sends_club_id_teacher_id_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX volunteer_letter_sends_club_id_teacher_id_index ON public.volunteer_letter_sends USING btree (club_id, teacher_id);


--
-- Name: volunteer_letter_sends_sent_at_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX volunteer_letter_sends_sent_at_index ON public.volunteer_letter_sends USING btree (sent_at);


--
-- Name: volunteer_letter_sends_sent_by_user_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX volunteer_letter_sends_sent_by_user_id_foreign ON public.volunteer_letter_sends USING btree (sent_by_user_id);


--
-- Name: volunteer_letter_sends_status_index; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX volunteer_letter_sends_status_index ON public.volunteer_letter_sends USING btree (status);


--
-- Name: volunteer_letter_sends_teacher_id_foreign; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX volunteer_letter_sends_teacher_id_foreign ON public.volunteer_letter_sends USING btree (teacher_id);


--
-- Name: audit_logs audit_logs_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.audit_logs
    ADD CONSTRAINT audit_logs_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: availabilities availabilities_location_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.availabilities
    ADD CONSTRAINT availabilities_location_id_foreign FOREIGN KEY (location_id) REFERENCES public.locations(id) ON DELETE CASCADE;


--
-- Name: availabilities availabilities_teacher_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.availabilities
    ADD CONSTRAINT availabilities_teacher_id_foreign FOREIGN KEY (teacher_id) REFERENCES public.teachers(id) ON DELETE CASCADE;


--
-- Name: bookings bookings_lesson_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bookings
    ADD CONSTRAINT bookings_lesson_id_foreign FOREIGN KEY (lesson_id) REFERENCES public.lessons(id) ON DELETE CASCADE;


--
-- Name: bookings bookings_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bookings
    ADD CONSTRAINT bookings_student_id_foreign FOREIGN KEY (student_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: cash_registers cash_registers_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cash_registers
    ADD CONSTRAINT cash_registers_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: certifications certifications_activity_type_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.certifications
    ADD CONSTRAINT certifications_activity_type_id_foreign FOREIGN KEY (activity_type_id) REFERENCES public.activity_types(id) ON DELETE SET NULL;


--
-- Name: club_activity_types club_activity_types_activity_type_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_activity_types
    ADD CONSTRAINT club_activity_types_activity_type_id_foreign FOREIGN KEY (activity_type_id) REFERENCES public.activity_types(id) ON DELETE CASCADE;


--
-- Name: club_activity_types club_activity_types_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_activity_types
    ADD CONSTRAINT club_activity_types_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: club_closure_days club_closure_days_closed_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_closure_days
    ADD CONSTRAINT club_closure_days_closed_by_user_id_foreign FOREIGN KEY (closed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: club_closure_days club_closure_days_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_closure_days
    ADD CONSTRAINT club_closure_days_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: club_closure_requests club_closure_requests_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_closure_requests
    ADD CONSTRAINT club_closure_requests_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: club_closure_requests club_closure_requests_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_closure_requests
    ADD CONSTRAINT club_closure_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: club_communication_logs club_communication_logs_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_communication_logs
    ADD CONSTRAINT club_communication_logs_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: club_communication_logs club_communication_logs_sent_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_communication_logs
    ADD CONSTRAINT club_communication_logs_sent_by_user_id_foreign FOREIGN KEY (sent_by_user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: club_custom_specialties club_custom_specialties_activity_type_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_custom_specialties
    ADD CONSTRAINT club_custom_specialties_activity_type_id_foreign FOREIGN KEY (activity_type_id) REFERENCES public.activity_types(id) ON DELETE CASCADE;


--
-- Name: club_custom_specialties club_custom_specialties_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_custom_specialties
    ADD CONSTRAINT club_custom_specialties_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: club_disciplines club_disciplines_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_disciplines
    ADD CONSTRAINT club_disciplines_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: club_disciplines club_disciplines_discipline_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_disciplines
    ADD CONSTRAINT club_disciplines_discipline_id_foreign FOREIGN KEY (discipline_id) REFERENCES public.disciplines(id) ON DELETE CASCADE;


--
-- Name: club_facilities club_facilities_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_facilities
    ADD CONSTRAINT club_facilities_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: club_managers club_managers_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_managers
    ADD CONSTRAINT club_managers_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: club_managers club_managers_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_managers
    ADD CONSTRAINT club_managers_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: club_open_slot_course_types club_open_slot_course_types_club_open_slot_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_open_slot_course_types
    ADD CONSTRAINT club_open_slot_course_types_club_open_slot_id_foreign FOREIGN KEY (club_open_slot_id) REFERENCES public.club_open_slots(id) ON DELETE CASCADE;


--
-- Name: club_open_slot_course_types club_open_slot_course_types_course_type_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_open_slot_course_types
    ADD CONSTRAINT club_open_slot_course_types_course_type_id_foreign FOREIGN KEY (course_type_id) REFERENCES public.course_types(id) ON DELETE CASCADE;


--
-- Name: club_open_slots club_open_slots_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_open_slots
    ADD CONSTRAINT club_open_slots_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: club_payroll_snapshots club_payroll_snapshots_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_payroll_snapshots
    ADD CONSTRAINT club_payroll_snapshots_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: club_payroll_snapshots club_payroll_snapshots_revoked_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_payroll_snapshots
    ADD CONSTRAINT club_payroll_snapshots_revoked_by_user_id_foreign FOREIGN KEY (revoked_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: club_payroll_snapshots club_payroll_snapshots_validated_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_payroll_snapshots
    ADD CONSTRAINT club_payroll_snapshots_validated_by_user_id_foreign FOREIGN KEY (validated_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: club_settings club_settings_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_settings
    ADD CONSTRAINT club_settings_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: club_students club_students_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_students
    ADD CONSTRAINT club_students_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: club_students club_students_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_students
    ADD CONSTRAINT club_students_student_id_foreign FOREIGN KEY (student_id) REFERENCES public.students(id) ON DELETE CASCADE;


--
-- Name: club_teachers club_teachers_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_teachers
    ADD CONSTRAINT club_teachers_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: club_teachers club_teachers_teacher_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_teachers
    ADD CONSTRAINT club_teachers_teacher_id_foreign FOREIGN KEY (teacher_id) REFERENCES public.teachers(id) ON DELETE CASCADE;


--
-- Name: club_user club_user_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_user
    ADD CONSTRAINT club_user_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: club_user club_user_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.club_user
    ADD CONSTRAINT club_user_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: clubs clubs_activity_type_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.clubs
    ADD CONSTRAINT clubs_activity_type_id_foreign FOREIGN KEY (activity_type_id) REFERENCES public.activity_types(id) ON DELETE SET NULL;


--
-- Name: course_assignments course_assignments_contract_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.course_assignments
    ADD CONSTRAINT course_assignments_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES public.teacher_contracts(id) ON DELETE SET NULL;


--
-- Name: course_assignments course_assignments_course_slot_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.course_assignments
    ADD CONSTRAINT course_assignments_course_slot_id_foreign FOREIGN KEY (course_slot_id) REFERENCES public.course_slots(id) ON DELETE CASCADE;


--
-- Name: course_assignments course_assignments_teacher_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.course_assignments
    ADD CONSTRAINT course_assignments_teacher_id_foreign FOREIGN KEY (teacher_id) REFERENCES public.teachers(id) ON DELETE CASCADE;


--
-- Name: course_slots course_slots_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.course_slots
    ADD CONSTRAINT course_slots_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: course_slots course_slots_course_type_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.course_slots
    ADD CONSTRAINT course_slots_course_type_id_foreign FOREIGN KEY (course_type_id) REFERENCES public.course_types(id) ON DELETE CASCADE;


--
-- Name: course_slots course_slots_facility_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.course_slots
    ADD CONSTRAINT course_slots_facility_id_foreign FOREIGN KEY (facility_id) REFERENCES public.club_facilities(id) ON DELETE CASCADE;


--
-- Name: course_types course_types_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.course_types
    ADD CONSTRAINT course_types_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE SET NULL;


--
-- Name: course_types course_types_discipline_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.course_types
    ADD CONSTRAINT course_types_discipline_id_foreign FOREIGN KEY (discipline_id) REFERENCES public.disciplines(id) ON DELETE CASCADE;


--
-- Name: disciplines disciplines_activity_type_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.disciplines
    ADD CONSTRAINT disciplines_activity_type_id_foreign FOREIGN KEY (activity_type_id) REFERENCES public.activity_types(id) ON DELETE CASCADE;


--
-- Name: facilities facilities_activity_type_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.facilities
    ADD CONSTRAINT facilities_activity_type_id_foreign FOREIGN KEY (activity_type_id) REFERENCES public.activity_types(id) ON DELETE CASCADE;


--
-- Name: bookings fk_bookings_student_id; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bookings
    ADD CONSTRAINT fk_bookings_student_id FOREIGN KEY (student_id) REFERENCES public.students(id) ON UPDATE RESTRICT ON DELETE CASCADE;


--
-- Name: google_calendar_tokens google_calendar_tokens_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.google_calendar_tokens
    ADD CONSTRAINT google_calendar_tokens_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: lesson_action_logs lesson_action_logs_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_action_logs
    ADD CONSTRAINT lesson_action_logs_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: lesson_action_logs lesson_action_logs_lesson_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_action_logs
    ADD CONSTRAINT lesson_action_logs_lesson_id_foreign FOREIGN KEY (lesson_id) REFERENCES public.lessons(id) ON DELETE SET NULL;


--
-- Name: lesson_action_logs lesson_action_logs_performed_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_action_logs
    ADD CONSTRAINT lesson_action_logs_performed_by_user_id_foreign FOREIGN KEY (performed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: lesson_action_logs lesson_action_logs_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_action_logs
    ADD CONSTRAINT lesson_action_logs_student_id_foreign FOREIGN KEY (student_id) REFERENCES public.students(id) ON DELETE SET NULL;


--
-- Name: lesson_action_logs lesson_action_logs_subscription_instance_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_action_logs
    ADD CONSTRAINT lesson_action_logs_subscription_instance_id_foreign FOREIGN KEY (subscription_instance_id) REFERENCES public.subscription_instances(id) ON DELETE SET NULL;


--
-- Name: lesson_movement_histories lesson_movement_histories_cascade_from_lesson_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_movement_histories
    ADD CONSTRAINT lesson_movement_histories_cascade_from_lesson_id_foreign FOREIGN KEY (cascade_from_lesson_id) REFERENCES public.lessons(id) ON DELETE SET NULL;


--
-- Name: lesson_movement_histories lesson_movement_histories_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_movement_histories
    ADD CONSTRAINT lesson_movement_histories_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: lesson_movement_histories lesson_movement_histories_lesson_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_movement_histories
    ADD CONSTRAINT lesson_movement_histories_lesson_id_foreign FOREIGN KEY (lesson_id) REFERENCES public.lessons(id) ON DELETE SET NULL;


--
-- Name: lesson_movement_histories lesson_movement_histories_performed_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_movement_histories
    ADD CONSTRAINT lesson_movement_histories_performed_by_user_id_foreign FOREIGN KEY (performed_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: lesson_movement_histories lesson_movement_histories_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_movement_histories
    ADD CONSTRAINT lesson_movement_histories_student_id_foreign FOREIGN KEY (student_id) REFERENCES public.students(id) ON DELETE SET NULL;


--
-- Name: lesson_recurring_slots lesson_recurring_slots_lesson_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_recurring_slots
    ADD CONSTRAINT lesson_recurring_slots_lesson_id_foreign FOREIGN KEY (lesson_id) REFERENCES public.lessons(id) ON DELETE CASCADE;


--
-- Name: lesson_recurring_slots lesson_recurring_slots_recurring_slot_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_recurring_slots
    ADD CONSTRAINT lesson_recurring_slots_recurring_slot_id_foreign FOREIGN KEY (recurring_slot_id) REFERENCES public.recurring_slots(id) ON DELETE CASCADE;


--
-- Name: lesson_recurring_slots lesson_recurring_slots_subscription_instance_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_recurring_slots
    ADD CONSTRAINT lesson_recurring_slots_subscription_instance_id_foreign FOREIGN KEY (subscription_instance_id) REFERENCES public.subscription_instances(id) ON DELETE CASCADE;


--
-- Name: lesson_replacements lesson_replacements_lesson_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_replacements
    ADD CONSTRAINT lesson_replacements_lesson_id_foreign FOREIGN KEY (lesson_id) REFERENCES public.lessons(id) ON DELETE CASCADE;


--
-- Name: lesson_replacements lesson_replacements_original_teacher_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_replacements
    ADD CONSTRAINT lesson_replacements_original_teacher_id_foreign FOREIGN KEY (original_teacher_id) REFERENCES public.teachers(id) ON DELETE CASCADE;


--
-- Name: lesson_replacements lesson_replacements_replacement_teacher_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_replacements
    ADD CONSTRAINT lesson_replacements_replacement_teacher_id_foreign FOREIGN KEY (replacement_teacher_id) REFERENCES public.teachers(id) ON DELETE CASCADE;


--
-- Name: lesson_student lesson_student_lesson_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_student
    ADD CONSTRAINT lesson_student_lesson_id_foreign FOREIGN KEY (lesson_id) REFERENCES public.lessons(id) ON DELETE CASCADE;


--
-- Name: lesson_student lesson_student_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lesson_student
    ADD CONSTRAINT lesson_student_student_id_foreign FOREIGN KEY (student_id) REFERENCES public.students(id) ON DELETE CASCADE;


--
-- Name: lessons lessons_cancellation_certificate_submitted_by_student_id_foreig; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lessons
    ADD CONSTRAINT lessons_cancellation_certificate_submitted_by_student_id_foreig FOREIGN KEY (cancellation_certificate_submitted_by_student_id) REFERENCES public.students(id) ON DELETE SET NULL;


--
-- Name: lessons lessons_cancelled_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lessons
    ADD CONSTRAINT lessons_cancelled_by_user_id_foreign FOREIGN KEY (cancelled_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: lessons lessons_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lessons
    ADD CONSTRAINT lessons_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: lessons lessons_course_type_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lessons
    ADD CONSTRAINT lessons_course_type_id_foreign FOREIGN KEY (course_type_id) REFERENCES public.course_types(id) ON DELETE CASCADE;


--
-- Name: lessons lessons_location_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lessons
    ADD CONSTRAINT lessons_location_id_foreign FOREIGN KEY (location_id) REFERENCES public.locations(id) ON DELETE CASCADE;


--
-- Name: lessons lessons_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lessons
    ADD CONSTRAINT lessons_student_id_foreign FOREIGN KEY (student_id) REFERENCES public.students(id) ON DELETE CASCADE;


--
-- Name: lessons lessons_teacher_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.lessons
    ADD CONSTRAINT lessons_teacher_id_foreign FOREIGN KEY (teacher_id) REFERENCES public.teachers(id) ON DELETE CASCADE;


--
-- Name: login_attempts login_attempts_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.login_attempts
    ADD CONSTRAINT login_attempts_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: notifications notifications_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notifications
    ADD CONSTRAINT notifications_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: payments payments_lesson_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_lesson_id_foreign FOREIGN KEY (lesson_id) REFERENCES public.lessons(id) ON DELETE CASCADE;


--
-- Name: payments payments_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_student_id_foreign FOREIGN KEY (student_id) REFERENCES public.students(id) ON DELETE CASCADE;


--
-- Name: products products_category_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_category_id_foreign FOREIGN KEY (category_id) REFERENCES public.product_categories(id) ON DELETE CASCADE;


--
-- Name: products products_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.products
    ADD CONSTRAINT products_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: profiles profiles_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.profiles
    ADD CONSTRAINT profiles_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: recurring_slot_subscriptions recurring_slot_subscriptions_recurring_slot_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recurring_slot_subscriptions
    ADD CONSTRAINT recurring_slot_subscriptions_recurring_slot_id_foreign FOREIGN KEY (recurring_slot_id) REFERENCES public.recurring_slots(id) ON DELETE CASCADE;


--
-- Name: recurring_slot_subscriptions recurring_slot_subscriptions_subscription_instance_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recurring_slot_subscriptions
    ADD CONSTRAINT recurring_slot_subscriptions_subscription_instance_id_foreign FOREIGN KEY (subscription_instance_id) REFERENCES public.subscription_instances(id) ON DELETE CASCADE;


--
-- Name: recurring_slots recurring_slots_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recurring_slots
    ADD CONSTRAINT recurring_slots_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: recurring_slots recurring_slots_course_type_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recurring_slots
    ADD CONSTRAINT recurring_slots_course_type_id_foreign FOREIGN KEY (course_type_id) REFERENCES public.course_types(id) ON DELETE SET NULL;


--
-- Name: recurring_slots recurring_slots_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recurring_slots
    ADD CONSTRAINT recurring_slots_student_id_foreign FOREIGN KEY (student_id) REFERENCES public.students(id) ON DELETE CASCADE;


--
-- Name: recurring_slots recurring_slots_teacher_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.recurring_slots
    ADD CONSTRAINT recurring_slots_teacher_id_foreign FOREIGN KEY (teacher_id) REFERENCES public.teachers(id) ON DELETE CASCADE;


--
-- Name: skills skills_activity_type_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.skills
    ADD CONSTRAINT skills_activity_type_id_foreign FOREIGN KEY (activity_type_id) REFERENCES public.activity_types(id) ON DELETE SET NULL;


--
-- Name: social_posts social_posts_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.social_posts
    ADD CONSTRAINT social_posts_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE SET NULL;


--
-- Name: student_disciplines student_disciplines_discipline_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_disciplines
    ADD CONSTRAINT student_disciplines_discipline_id_foreign FOREIGN KEY (discipline_id) REFERENCES public.disciplines(id) ON DELETE CASCADE;


--
-- Name: student_disciplines student_disciplines_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_disciplines
    ADD CONSTRAINT student_disciplines_student_id_foreign FOREIGN KEY (student_id) REFERENCES public.students(id) ON DELETE CASCADE;


--
-- Name: student_family_links student_family_links_created_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_family_links
    ADD CONSTRAINT student_family_links_created_by_foreign FOREIGN KEY (created_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: student_family_links student_family_links_linked_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_family_links
    ADD CONSTRAINT student_family_links_linked_student_id_foreign FOREIGN KEY (linked_student_id) REFERENCES public.students(id) ON DELETE CASCADE;


--
-- Name: student_family_links student_family_links_primary_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_family_links
    ADD CONSTRAINT student_family_links_primary_student_id_foreign FOREIGN KEY (primary_student_id) REFERENCES public.students(id) ON DELETE CASCADE;


--
-- Name: student_medical_documents student_medical_documents_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_medical_documents
    ADD CONSTRAINT student_medical_documents_student_id_foreign FOREIGN KEY (student_id) REFERENCES public.students(id) ON DELETE CASCADE;


--
-- Name: student_preferences student_preferences_course_type_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_preferences
    ADD CONSTRAINT student_preferences_course_type_id_foreign FOREIGN KEY (course_type_id) REFERENCES public.course_types(id) ON DELETE CASCADE;


--
-- Name: student_preferences student_preferences_discipline_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_preferences
    ADD CONSTRAINT student_preferences_discipline_id_foreign FOREIGN KEY (discipline_id) REFERENCES public.disciplines(id) ON DELETE CASCADE;


--
-- Name: student_preferences student_preferences_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.student_preferences
    ADD CONSTRAINT student_preferences_student_id_foreign FOREIGN KEY (student_id) REFERENCES public.students(id) ON DELETE CASCADE;


--
-- Name: students students_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.students
    ADD CONSTRAINT students_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE SET NULL;


--
-- Name: students students_linked_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.students
    ADD CONSTRAINT students_linked_by_user_id_foreign FOREIGN KEY (linked_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: students students_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.students
    ADD CONSTRAINT students_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: subscription_templates sub_template_club_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_templates
    ADD CONSTRAINT sub_template_club_fk FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: subscription_template_course_types sub_template_course_type_id_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_template_course_types
    ADD CONSTRAINT sub_template_course_type_id_fk FOREIGN KEY (course_type_id) REFERENCES public.course_types(id) ON DELETE CASCADE;


--
-- Name: subscriptions sub_template_fk_v2; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscriptions
    ADD CONSTRAINT sub_template_fk_v2 FOREIGN KEY (subscription_template_id) REFERENCES public.subscription_templates(id) ON DELETE CASCADE;


--
-- Name: subscription_template_course_types sub_template_id_fk; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_template_course_types
    ADD CONSTRAINT sub_template_id_fk FOREIGN KEY (subscription_template_id) REFERENCES public.subscription_templates(id) ON DELETE CASCADE;


--
-- Name: subscription_course_types subscription_course_types_discipline_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_course_types
    ADD CONSTRAINT subscription_course_types_discipline_id_foreign FOREIGN KEY (discipline_id) REFERENCES public.disciplines(id) ON DELETE CASCADE;


--
-- Name: subscription_course_types subscription_course_types_subscription_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_course_types
    ADD CONSTRAINT subscription_course_types_subscription_id_foreign FOREIGN KEY (subscription_id) REFERENCES public.subscriptions(id) ON DELETE CASCADE;


--
-- Name: subscription_instance_students subscription_instance_students_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_instance_students
    ADD CONSTRAINT subscription_instance_students_student_id_foreign FOREIGN KEY (student_id) REFERENCES public.students(id) ON DELETE CASCADE;


--
-- Name: subscription_instance_students subscription_instance_students_subscription_instance_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_instance_students
    ADD CONSTRAINT subscription_instance_students_subscription_instance_id_foreign FOREIGN KEY (subscription_instance_id) REFERENCES public.subscription_instances(id) ON DELETE CASCADE;


--
-- Name: subscription_instances subscription_instances_subscription_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_instances
    ADD CONSTRAINT subscription_instances_subscription_id_foreign FOREIGN KEY (subscription_id) REFERENCES public.subscriptions(id) ON DELETE CASCADE;


--
-- Name: subscription_instances subscription_instances_teacher_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_instances
    ADD CONSTRAINT subscription_instances_teacher_id_foreign FOREIGN KEY (teacher_id) REFERENCES public.teachers(id) ON DELETE SET NULL;


--
-- Name: subscription_lessons subscription_lessons_lesson_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_lessons
    ADD CONSTRAINT subscription_lessons_lesson_id_foreign FOREIGN KEY (lesson_id) REFERENCES public.lessons(id) ON DELETE CASCADE;


--
-- Name: subscription_lessons subscription_lessons_subscription_instance_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_lessons
    ADD CONSTRAINT subscription_lessons_subscription_instance_id_foreign FOREIGN KEY (subscription_instance_id) REFERENCES public.subscription_instances(id) ON DELETE CASCADE;


--
-- Name: subscription_rebalances subscription_rebalances_applied_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_rebalances
    ADD CONSTRAINT subscription_rebalances_applied_by_foreign FOREIGN KEY (applied_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: subscription_rebalances subscription_rebalances_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_rebalances
    ADD CONSTRAINT subscription_rebalances_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: subscription_rebalances subscription_rebalances_reverted_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_rebalances
    ADD CONSTRAINT subscription_rebalances_reverted_by_foreign FOREIGN KEY (reverted_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: subscription_recurring_slots subscription_recurring_slots_open_slot_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_recurring_slots
    ADD CONSTRAINT subscription_recurring_slots_open_slot_id_foreign FOREIGN KEY (open_slot_id) REFERENCES public.club_open_slots(id) ON DELETE SET NULL;


--
-- Name: subscription_recurring_slots subscription_recurring_slots_student_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_recurring_slots
    ADD CONSTRAINT subscription_recurring_slots_student_id_foreign FOREIGN KEY (student_id) REFERENCES public.students(id) ON DELETE CASCADE;


--
-- Name: subscription_recurring_slots subscription_recurring_slots_subscription_instance_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_recurring_slots
    ADD CONSTRAINT subscription_recurring_slots_subscription_instance_id_foreign FOREIGN KEY (subscription_instance_id) REFERENCES public.subscription_instances(id) ON DELETE CASCADE;


--
-- Name: subscription_recurring_slots subscription_recurring_slots_teacher_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_recurring_slots
    ADD CONSTRAINT subscription_recurring_slots_teacher_id_foreign FOREIGN KEY (teacher_id) REFERENCES public.teachers(id) ON DELETE CASCADE;


--
-- Name: subscriptions subscriptions_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscriptions
    ADD CONSTRAINT subscriptions_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: teacher_certifications teacher_certifications_certification_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_certifications
    ADD CONSTRAINT teacher_certifications_certification_id_foreign FOREIGN KEY (certification_id) REFERENCES public.certifications(id) ON DELETE CASCADE;


--
-- Name: teacher_certifications teacher_certifications_teacher_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_certifications
    ADD CONSTRAINT teacher_certifications_teacher_id_foreign FOREIGN KEY (teacher_id) REFERENCES public.teachers(id) ON DELETE CASCADE;


--
-- Name: teacher_certifications teacher_certifications_verified_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_certifications
    ADD CONSTRAINT teacher_certifications_verified_by_foreign FOREIGN KEY (verified_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: teacher_contracts teacher_contracts_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_contracts
    ADD CONSTRAINT teacher_contracts_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: teacher_contracts teacher_contracts_teacher_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_contracts
    ADD CONSTRAINT teacher_contracts_teacher_id_foreign FOREIGN KEY (teacher_id) REFERENCES public.teachers(id) ON DELETE CASCADE;


--
-- Name: teacher_disciplines teacher_disciplines_discipline_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_disciplines
    ADD CONSTRAINT teacher_disciplines_discipline_id_foreign FOREIGN KEY (discipline_id) REFERENCES public.disciplines(id) ON DELETE CASCADE;


--
-- Name: teacher_disciplines teacher_disciplines_teacher_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_disciplines
    ADD CONSTRAINT teacher_disciplines_teacher_id_foreign FOREIGN KEY (teacher_id) REFERENCES public.teachers(id) ON DELETE CASCADE;


--
-- Name: teacher_skills teacher_skills_skill_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_skills
    ADD CONSTRAINT teacher_skills_skill_id_foreign FOREIGN KEY (skill_id) REFERENCES public.skills(id) ON DELETE CASCADE;


--
-- Name: teacher_skills teacher_skills_teacher_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_skills
    ADD CONSTRAINT teacher_skills_teacher_id_foreign FOREIGN KEY (teacher_id) REFERENCES public.teachers(id) ON DELETE CASCADE;


--
-- Name: teacher_skills teacher_skills_verified_by_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teacher_skills
    ADD CONSTRAINT teacher_skills_verified_by_foreign FOREIGN KEY (verified_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: teachers teachers_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teachers
    ADD CONSTRAINT teachers_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE SET NULL;


--
-- Name: teachers teachers_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.teachers
    ADD CONSTRAINT teachers_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: transaction_items transaction_items_product_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.transaction_items
    ADD CONSTRAINT transaction_items_product_id_foreign FOREIGN KEY (product_id) REFERENCES public.products(id) ON DELETE SET NULL;


--
-- Name: transaction_items transaction_items_transaction_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.transaction_items
    ADD CONSTRAINT transaction_items_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES public.transactions(id) ON DELETE CASCADE;


--
-- Name: transactions transactions_cash_register_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_cash_register_id_foreign FOREIGN KEY (cash_register_id) REFERENCES public.cash_registers(id) ON DELETE CASCADE;


--
-- Name: transactions transactions_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: transactions transactions_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.transactions
    ADD CONSTRAINT transactions_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: trusted_devices trusted_devices_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.trusted_devices
    ADD CONSTRAINT trusted_devices_user_id_foreign FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: users users_household_root_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_household_root_id_foreign FOREIGN KEY (household_root_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: volunteer_letter_sends volunteer_letter_sends_club_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.volunteer_letter_sends
    ADD CONSTRAINT volunteer_letter_sends_club_id_foreign FOREIGN KEY (club_id) REFERENCES public.clubs(id) ON DELETE CASCADE;


--
-- Name: volunteer_letter_sends volunteer_letter_sends_sent_by_user_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.volunteer_letter_sends
    ADD CONSTRAINT volunteer_letter_sends_sent_by_user_id_foreign FOREIGN KEY (sent_by_user_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: volunteer_letter_sends volunteer_letter_sends_teacher_id_foreign; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.volunteer_letter_sends
    ADD CONSTRAINT volunteer_letter_sends_teacher_id_foreign FOREIGN KEY (teacher_id) REFERENCES public.teachers(id) ON DELETE CASCADE;


--
-- PostgreSQL database dump complete
--


