-- ============================================================
-- StayRent - Complete Database Schema (PostgreSQL 14+)
--
-- Canonical schema for StayRent. This is the authoritative PostgreSQL
-- schema generated from the migrated MariaDB -> PostgreSQL live database
-- (pg_dump --schema-only). It includes all enum types (stayrent_enum_N),
-- tables, foreign keys, and the set_updated_at() trigger.
--
-- To build a fresh database from scratch:
--   1. CREATE DATABASE stayrent;          (owner stayrent_app)
--   2. psql -U stayrent_app -d stayrent -f database/schema.pg.sql
--   3. psql -U stayrent_app -d stayrent -f database/seeds/reference_data.pg.sql
--      (catalog/reference data: property_types, room_types, amenities,
--       service_categories, subscription_plans, platform_settings --
--       schema-only dump carries no data)
--   4. Optionally load a dev/test seed from database/seeds/.
--
-- NOTE: The MySQL canonical schema is preserved at database/schema.sql
-- for reference/history. This schema.pg.sql is the live canonical schema.
-- ============================================================

--
-- PostgreSQL database dump
--

\restrict CmstYbLhZ9ubHrBvBBMV9xvbz7c1qyGrwizG99Xv6GvvZd8FrApKl075Tt8CHnV

-- Dumped from database version 18.6
-- Dumped by pg_dump version 18.6

SET statement_timeout = 0;
SET lock_timeout = 0;
SET idle_in_transaction_session_timeout = 0;
SET transaction_timeout = 0;
SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;
SELECT pg_catalog.set_config('search_path', '', false);
SET check_function_bodies = false;
SET xmloption = content;
SET client_min_messages = warning;
SET row_security = off;

--
-- Name: public; Type: SCHEMA; Schema: -; Owner: -
--

-- *not* creating schema, since initdb creates it


--
-- Name: SCHEMA public; Type: COMMENT; Schema: -; Owner: -
--

COMMENT ON SCHEMA public IS '';


--
-- Name: stayrent_enum_1; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_1 AS ENUM (
    'pending',
    'confirmed',
    'active',
    'completed',
    'cancelled'
);


--
-- Name: stayrent_enum_10; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_10 AS ENUM (
    'pending',
    'accepted',
    'completed',
    'cancelled'
);


--
-- Name: stayrent_enum_11; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_11 AS ENUM (
    'unpaid',
    'paid'
);


--
-- Name: stayrent_enum_12; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_12 AS ENUM (
    'active',
    'paused',
    'cancelled',
    'expired',
    'completed'
);


--
-- Name: stayrent_enum_13; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_13 AS ENUM (
    'weekly',
    'monthly'
);


--
-- Name: stayrent_enum_14; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_14 AS ENUM (
    'railway_station',
    'metro_station',
    'police_station',
    'hospital',
    'college',
    'university',
    'post_office'
);


--
-- Name: stayrent_enum_15; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_15 AS ENUM (
    'pending',
    'active',
    'expired',
    'cancelled'
);


--
-- Name: stayrent_enum_16; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_16 AS ENUM (
    'pending',
    'verified',
    'rejected'
);


--
-- Name: stayrent_enum_17; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_17 AS ENUM (
    'pending',
    'completed',
    'failed',
    'refunded'
);


--
-- Name: stayrent_enum_18; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_18 AS ENUM (
    'booking',
    'subscription',
    'food_order',
    'food_subscription'
);


--
-- Name: stayrent_enum_19; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_19 AS ENUM (
    'razorpay',
    'manual'
);


--
-- Name: stayrent_enum_2; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_2 AS ENUM (
    'service',
    'food_order',
    'food_subscription'
);


--
-- Name: stayrent_enum_20; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_20 AS ENUM (
    'created',
    'paid',
    'failed',
    'expired',
    'refunded'
);


--
-- Name: stayrent_enum_21; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_21 AS ENUM (
    'refunded'
);


--
-- Name: stayrent_enum_22; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_22 AS ENUM (
    'string',
    'int',
    'bool',
    'json'
);


--
-- Name: stayrent_enum_23; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_23 AS ENUM (
    'active',
    'pending',
    'rejected',
    'inactive'
);


--
-- Name: stayrent_enum_24; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_24 AS ENUM (
    'unfurnished',
    'semi_furnished',
    'fully_furnished'
);


--
-- Name: stayrent_enum_25; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_25 AS ENUM (
    'home_cook',
    'home_kitchen',
    'restaurant',
    'hotel',
    'mess'
);


--
-- Name: stayrent_enum_26; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_26 AS ENUM (
    'veg',
    'non_veg',
    'both'
);


--
-- Name: stayrent_enum_27; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_27 AS ENUM (
    'pending',
    'processed',
    'rejected'
);


--
-- Name: stayrent_enum_28; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_28 AS ENUM (
    'pending',
    'accepted',
    'in_progress',
    'completed',
    'cancelled'
);


--
-- Name: stayrent_enum_29; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_29 AS ENUM (
    'student',
    'citizen',
    'owner',
    'service_provider',
    'admin'
);


--
-- Name: stayrent_enum_3; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_3 AS ENUM (
    'pending',
    'deducted',
    'paid',
    'refunded'
);


--
-- Name: stayrent_enum_30; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_30 AS ENUM (
    'male',
    'female',
    'other'
);


--
-- Name: stayrent_enum_31; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_31 AS ENUM (
    'government_id',
    'police_verification',
    'ownership_proof',
    'certificate',
    'other'
);


--
-- Name: stayrent_enum_32; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_32 AS ENUM (
    'pending',
    'approved',
    'rejected'
);


--
-- Name: stayrent_enum_33; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_33 AS ENUM (
    'credit',
    'debit',
    'hold',
    'release'
);


--
-- Name: stayrent_enum_34; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_34 AS ENUM (
    'service',
    'food_order',
    'food_subscription',
    'refund',
    'withdrawal'
);


--
-- Name: stayrent_enum_35; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_35 AS ENUM (
    'mon',
    'tue',
    'wed',
    'thu',
    'fri',
    'sat',
    'sun'
);


--
-- Name: stayrent_enum_4; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_4 AS ENUM (
    'property',
    'booking',
    'service',
    'user',
    'other'
);


--
-- Name: stayrent_enum_5; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_5 AS ENUM (
    'open',
    'in_review',
    'resolved',
    'closed'
);


--
-- Name: stayrent_enum_6; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_6 AS ENUM (
    'sos',
    'fire',
    'medical',
    'theft',
    'other'
);


--
-- Name: stayrent_enum_7; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_7 AS ENUM (
    'sent',
    'acknowledged',
    'resolved'
);


--
-- Name: stayrent_enum_8; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_8 AS ENUM (
    'menu_pdf',
    'menu_image',
    'food_photo'
);


--
-- Name: stayrent_enum_9; Type: TYPE; Schema: public; Owner: -
--

CREATE TYPE public.stayrent_enum_9 AS ENUM (
    'breakfast',
    'lunch',
    'dinner',
    'four_meals'
);


--
-- Name: set_updated_at(); Type: FUNCTION; Schema: public; Owner: -
--

CREATE FUNCTION public.set_updated_at() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
  NEW.updated_at := CURRENT_TIMESTAMP;
  RETURN NEW;
END;
$$;


SET default_tablespace = '';

SET default_table_access_method = heap;

--
-- Name: admin_logs; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.admin_logs (
    id bigint NOT NULL,
    admin_id integer,
    action character varying(150) NOT NULL,
    target_type character varying(100),
    target_id integer,
    details text,
    ip_address character varying(45),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: admin_logs_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.admin_logs ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.admin_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: amenities; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.amenities (
    id bigint NOT NULL,
    name character varying(100) NOT NULL,
    icon character varying(50),
    category character varying(50),
    is_active boolean DEFAULT true NOT NULL
);


--
-- Name: amenities_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.amenities ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.amenities_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: bookings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.bookings (
    id bigint NOT NULL,
    property_id integer NOT NULL,
    student_id integer NOT NULL,
    owner_id integer NOT NULL,
    start_date date,
    end_date date,
    total_amount numeric(10,2) DEFAULT 0.00 NOT NULL,
    status public.stayrent_enum_1 DEFAULT 'pending'::public.stayrent_enum_1,
    notes text,
    cancellation_reason text,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: bookings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.bookings ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.bookings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: cities; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.cities (
    id bigint NOT NULL,
    name character varying(100) NOT NULL,
    state character varying(100) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: cities_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.cities ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.cities_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: commissions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.commissions (
    id bigint NOT NULL,
    service_request_id integer,
    food_order_id integer,
    food_subscription_id integer,
    source public.stayrent_enum_2 DEFAULT 'service'::public.stayrent_enum_2,
    provider_id integer NOT NULL,
    service_amount numeric(10,2) NOT NULL,
    commission_rate numeric(5,2) NOT NULL,
    commission_amount numeric(10,2) NOT NULL,
    status public.stayrent_enum_3 DEFAULT 'pending'::public.stayrent_enum_3,
    paid_at timestamp without time zone,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: commissions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.commissions ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.commissions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: complaints; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.complaints (
    id bigint NOT NULL,
    user_id integer NOT NULL,
    target_type public.stayrent_enum_4 NOT NULL,
    target_id integer,
    subject character varying(255) NOT NULL,
    description text NOT NULL,
    status public.stayrent_enum_5 DEFAULT 'open'::public.stayrent_enum_5,
    admin_remarks text,
    resolved_by integer,
    resolved_at timestamp without time zone,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: complaints_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.complaints ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.complaints_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: contact_messages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.contact_messages (
    id bigint NOT NULL,
    name character varying(120) NOT NULL,
    email character varying(190) NOT NULL,
    phone character varying(30),
    subject character varying(255) NOT NULL,
    message text NOT NULL,
    ip_address character varying(45),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    status character varying(12) DEFAULT 'unread'::character varying NOT NULL,
    admin_reply text,
    replied_at timestamp without time zone,
    read_at timestamp without time zone,
    updated_at timestamp without time zone
);


--
-- Name: contact_messages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.contact_messages ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.contact_messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: conversations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.conversations (
    id bigint NOT NULL,
    sender_id integer NOT NULL,
    receiver_id integer NOT NULL,
    property_id integer,
    last_message text,
    last_message_at timestamp without time zone,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: conversations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.conversations ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.conversations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: email_verifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.email_verifications (
    id bigint NOT NULL,
    user_id integer NOT NULL,
    token character varying(255) NOT NULL,
    expires_at timestamp without time zone NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: email_verifications_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.email_verifications ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.email_verifications_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: emergency_alerts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.emergency_alerts (
    id bigint NOT NULL,
    user_id integer NOT NULL,
    latitude numeric(10,7) NOT NULL,
    longitude numeric(10,7) NOT NULL,
    message text,
    alert_type public.stayrent_enum_6 DEFAULT 'sos'::public.stayrent_enum_6,
    status public.stayrent_enum_7 DEFAULT 'sent'::public.stayrent_enum_7,
    sent_to text,
    resolved_at timestamp without time zone,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: emergency_alerts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.emergency_alerts ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.emergency_alerts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: emergency_contacts; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.emergency_contacts (
    id bigint NOT NULL,
    user_id integer NOT NULL,
    name character varying(150) NOT NULL,
    phone character varying(20) NOT NULL,
    relationship character varying(50),
    is_primary boolean DEFAULT false NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: emergency_contacts_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.emergency_contacts ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.emergency_contacts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: favorites; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.favorites (
    id bigint NOT NULL,
    user_id integer NOT NULL,
    property_id integer NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: favorites_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.favorites ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.favorites_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: food_media; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.food_media (
    id bigint NOT NULL,
    provider_id integer NOT NULL,
    media_type public.stayrent_enum_8 NOT NULL,
    file_path character varying(500) NOT NULL,
    caption character varying(200),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: food_media_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.food_media ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.food_media_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: food_orders; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.food_orders (
    id bigint NOT NULL,
    student_id integer NOT NULL,
    provider_id integer NOT NULL,
    plan_id integer,
    meal public.stayrent_enum_9 NOT NULL,
    item_name character varying(200),
    quantity smallint DEFAULT 1 NOT NULL,
    scheduled_date date NOT NULL,
    scheduled_time time without time zone,
    amount numeric(10,2) DEFAULT 0.00 NOT NULL,
    status public.stayrent_enum_10 DEFAULT 'pending'::public.stayrent_enum_10,
    payment_status public.stayrent_enum_11 DEFAULT 'unpaid'::public.stayrent_enum_11,
    paid_at timestamp without time zone,
    completed_at timestamp without time zone,
    address text,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: food_orders_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.food_orders ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.food_orders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: food_subscriptions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.food_subscriptions (
    id bigint NOT NULL,
    student_id integer NOT NULL,
    provider_id integer NOT NULL,
    plan_id integer NOT NULL,
    status public.stayrent_enum_12 DEFAULT 'active'::public.stayrent_enum_12,
    start_date date NOT NULL,
    end_date date NOT NULL,
    total_amount numeric(10,2) DEFAULT 0.00 NOT NULL,
    address text,
    payment_status public.stayrent_enum_11 DEFAULT 'unpaid'::public.stayrent_enum_11,
    paid_at timestamp without time zone,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: food_subscriptions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.food_subscriptions ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.food_subscriptions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: jwt_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.jwt_tokens (
    id bigint NOT NULL,
    user_id integer NOT NULL,
    token text NOT NULL,
    device_info character varying(255),
    is_revoked boolean DEFAULT false NOT NULL,
    expires_at timestamp without time zone NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: jwt_tokens_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.jwt_tokens ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.jwt_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: meal_plans; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.meal_plans (
    id bigint NOT NULL,
    provider_id integer NOT NULL,
    plan_name character varying(100) NOT NULL,
    description text,
    price numeric(10,2) DEFAULT 0.00 NOT NULL,
    duration public.stayrent_enum_13 DEFAULT 'monthly'::public.stayrent_enum_13,
    included_meals text[],
    delivery_time time without time zone,
    available_days text[],
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: meal_plans_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.meal_plans ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.meal_plans_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: messages; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.messages (
    id bigint NOT NULL,
    conversation_id integer NOT NULL,
    sender_id integer NOT NULL,
    message text NOT NULL,
    is_read boolean DEFAULT false NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: messages_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.messages ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: nearby_locations; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.nearby_locations (
    id bigint NOT NULL,
    property_id integer NOT NULL,
    location_type public.stayrent_enum_14 NOT NULL,
    name character varying(255) NOT NULL,
    distance_km numeric(5,2),
    latitude numeric(10,7),
    longitude numeric(10,7),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: nearby_locations_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.nearby_locations ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.nearby_locations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: newsletter_subscribers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.newsletter_subscribers (
    id bigint NOT NULL,
    email character varying(190) NOT NULL,
    ip_address character varying(45),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: newsletter_subscribers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.newsletter_subscribers ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.newsletter_subscribers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: notifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.notifications (
    id bigint NOT NULL,
    user_id integer NOT NULL,
    title character varying(255) NOT NULL,
    message text NOT NULL,
    type character varying(50),
    data text,
    is_read boolean DEFAULT false NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: notifications_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.notifications ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.notifications_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: otp_sends; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.otp_sends (
    id bigint NOT NULL,
    phone character varying(20) NOT NULL,
    ip_address character varying(45),
    sent_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: otp_sends_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.otp_sends ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.otp_sends_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: owner_subscriptions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.owner_subscriptions (
    id bigint NOT NULL,
    owner_id integer NOT NULL,
    plan_id integer NOT NULL,
    start_date date NOT NULL,
    end_date date NOT NULL,
    status public.stayrent_enum_15 DEFAULT 'active'::public.stayrent_enum_15,
    payment_amount numeric(10,2) DEFAULT 0.00 NOT NULL,
    payment_method character varying(50),
    payment_reference character varying(255),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: owner_subscriptions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.owner_subscriptions ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.owner_subscriptions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: owner_verifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.owner_verifications (
    id bigint NOT NULL,
    user_id integer NOT NULL,
    government_id_type character varying(50),
    government_id_number character varying(100),
    pan_number character varying(20),
    government_id_photo character varying(500),
    ownership_proof_photo character varying(500),
    police_verification_status public.stayrent_enum_16 DEFAULT 'pending'::public.stayrent_enum_16,
    police_verification_doc character varying(500),
    admin_remarks text,
    verified_at timestamp without time zone,
    reviewed_by integer,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: owner_verifications_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.owner_verifications ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.owner_verifications_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: password_resets; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.password_resets (
    id bigint NOT NULL,
    user_id integer NOT NULL,
    token character varying(255) NOT NULL,
    expires_at timestamp without time zone NOT NULL,
    used_at timestamp without time zone,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: password_resets_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.password_resets ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.password_resets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: payment_orders; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.payment_orders (
    id bigint NOT NULL,
    user_id integer NOT NULL,
    kind public.stayrent_enum_18 NOT NULL,
    ref_id integer NOT NULL,
    amount numeric(10,2) NOT NULL,
    currency character(3) NOT NULL,
    gateway public.stayrent_enum_19 NOT NULL,
    gateway_order_id character varying(64),
    gateway_payment_id character varying(64),
    status public.stayrent_enum_20 DEFAULT 'created'::public.stayrent_enum_20,
    receipt character varying(64) NOT NULL,
    event_type character varying(64),
    paid_at timestamp without time zone,
    refunded_at timestamp without time zone,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: payment_orders_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.payment_orders ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.payment_orders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: payment_refunds; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.payment_refunds (
    id bigint NOT NULL,
    payment_order_id integer,
    payment_id integer,
    user_id integer NOT NULL,
    kind public.stayrent_enum_18,
    ref_id integer,
    amount numeric(10,2) NOT NULL,
    currency character(3) NOT NULL,
    gateway_payment_id character varying(64) NOT NULL,
    gateway_refund_id character varying(64) NOT NULL,
    status public.stayrent_enum_21 DEFAULT 'refunded'::public.stayrent_enum_21,
    metadata text,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: payment_refunds_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.payment_refunds ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.payment_refunds_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: payments; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.payments (
    id bigint NOT NULL,
    user_id integer NOT NULL,
    subscription_id integer,
    booking_id integer,
    food_order_id integer,
    food_subscription_id integer,
    payment_order_id integer,
    amount numeric(10,2) NOT NULL,
    payment_method character varying(50),
    payment_gateway character varying(50),
    transaction_id character varying(255),
    status public.stayrent_enum_17 DEFAULT 'pending'::public.stayrent_enum_17,
    description character varying(255),
    metadata text,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: payments_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.payments ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: phone_verifications; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.phone_verifications (
    id bigint NOT NULL,
    phone character varying(20) NOT NULL,
    ip_address character varying(45),
    device_info character varying(255),
    otp_hash character varying(255) NOT NULL,
    attempts integer DEFAULT 0 NOT NULL,
    is_verified boolean DEFAULT false NOT NULL,
    expires_at timestamp without time zone NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: phone_verifications_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.phone_verifications ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.phone_verifications_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: platform_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.platform_settings (
    id bigint NOT NULL,
    setting_key character varying(100) NOT NULL,
    setting_value text,
    setting_type public.stayrent_enum_22 DEFAULT 'string'::public.stayrent_enum_22,
    description text,
    updated_by integer,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: platform_settings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.platform_settings ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.platform_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: properties; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.properties (
    id bigint NOT NULL,
    owner_id integer NOT NULL,
    title character varying(255) NOT NULL,
    description text,
    property_type_id integer,
    room_type_id integer,
    address text NOT NULL,
    city character varying(100) NOT NULL,
    state character varying(100),
    latitude numeric(10,7),
    longitude numeric(10,7),
    rent_amount numeric(10,2) DEFAULT 0.00 NOT NULL,
    deposit_amount numeric(10,2) DEFAULT 0.00 NOT NULL,
    available_from date,
    is_available boolean DEFAULT true NOT NULL,
    is_featured boolean DEFAULT false NOT NULL,
    status public.stayrent_enum_23 DEFAULT 'pending'::public.stayrent_enum_23,
    total_rooms integer DEFAULT 1 NOT NULL,
    total_bathrooms integer DEFAULT 1 NOT NULL,
    floor_number integer,
    total_floors integer,
    furnishing_status public.stayrent_enum_24 DEFAULT 'unfurnished'::public.stayrent_enum_24,
    average_rating numeric(2,1) DEFAULT 0.0 NOT NULL,
    total_reviews integer DEFAULT 0 NOT NULL,
    view_count integer DEFAULT 0 NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: properties_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.properties ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.properties_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: property_amenities; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.property_amenities (
    id bigint NOT NULL,
    property_id integer NOT NULL,
    amenity_id integer NOT NULL
);


--
-- Name: property_amenities_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.property_amenities ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.property_amenities_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: property_images; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.property_images (
    id bigint NOT NULL,
    property_id integer NOT NULL,
    image_path character varying(500) NOT NULL,
    category character varying(60) NOT NULL,
    display_order integer DEFAULT 0 NOT NULL,
    is_cover boolean DEFAULT false NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: property_images_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.property_images ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.property_images_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: property_types; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.property_types (
    id bigint NOT NULL,
    name character varying(100) NOT NULL,
    slug character varying(100) NOT NULL,
    icon character varying(50),
    is_active boolean DEFAULT true NOT NULL
);


--
-- Name: property_types_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.property_types ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.property_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: provider_food_settings; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.provider_food_settings (
    id bigint NOT NULL,
    provider_id integer NOT NULL,
    food_type public.stayrent_enum_25 DEFAULT 'home_cook'::public.stayrent_enum_25,
    meal_preference public.stayrent_enum_26 DEFAULT 'both'::public.stayrent_enum_26,
    package_types text[] DEFAULT '{weekly,monthly}'::text[],
    delivery_radius_km numeric(5,1) DEFAULT 10.0 NOT NULL,
    cover_photo character varying(500),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: provider_food_settings_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.provider_food_settings ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.provider_food_settings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: provider_wallets; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.provider_wallets (
    id bigint NOT NULL,
    provider_id integer NOT NULL,
    balance numeric(12,2) DEFAULT 0.00 NOT NULL,
    total_earned numeric(12,2) DEFAULT 0.00 NOT NULL,
    total_withdrawn numeric(12,2) DEFAULT 0.00 NOT NULL,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: provider_wallets_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.provider_wallets ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.provider_wallets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: provider_withdrawals; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.provider_withdrawals (
    id bigint NOT NULL,
    provider_id integer NOT NULL,
    amount numeric(12,2) NOT NULL,
    status public.stayrent_enum_27 DEFAULT 'pending'::public.stayrent_enum_27,
    bank_name character varying(150),
    account_holder character varying(150),
    account_number character varying(50),
    ifsc_code character varying(20),
    admin_remark text,
    requested_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    processed_at timestamp without time zone
);


--
-- Name: provider_withdrawals_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.provider_withdrawals ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.provider_withdrawals_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: reviews; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.reviews (
    id bigint NOT NULL,
    property_id integer NOT NULL,
    booking_id integer,
    student_id integer NOT NULL,
    rating smallint NOT NULL,
    comment text,
    owner_reply text,
    replied_at timestamp without time zone,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: reviews_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.reviews ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.reviews_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: room_types; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.room_types (
    id bigint NOT NULL,
    name character varying(100) NOT NULL,
    slug character varying(100) NOT NULL,
    is_active boolean DEFAULT true NOT NULL
);


--
-- Name: room_types_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.room_types ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.room_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: service_categories; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.service_categories (
    id bigint NOT NULL,
    name character varying(100) NOT NULL,
    slug character varying(100) NOT NULL,
    description text,
    icon character varying(50),
    commission_rate numeric(5,2) DEFAULT 10.00 NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: service_categories_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.service_categories ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.service_categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: service_providers; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.service_providers (
    id bigint NOT NULL,
    user_id integer NOT NULL,
    category_id integer NOT NULL,
    business_name character varying(255),
    description text,
    experience_years integer,
    skills text,
    certificates text,
    service_area character varying(255),
    latitude numeric(10,7),
    longitude numeric(10,7),
    service_radius_km numeric(5,1) DEFAULT 10.0 NOT NULL,
    working_hours text,
    base_price numeric(10,2),
    price_unit character varying(50),
    is_verified boolean DEFAULT false NOT NULL,
    is_available boolean DEFAULT true NOT NULL,
    is_suspended boolean DEFAULT false NOT NULL,
    police_verification_status public.stayrent_enum_16 DEFAULT 'pending'::public.stayrent_enum_16,
    police_verification_doc character varying(500),
    government_id_type character varying(50),
    government_id_number character varying(100),
    government_id_photo character varying(500),
    rating numeric(2,1) DEFAULT 0.0 NOT NULL,
    total_reviews integer DEFAULT 0 NOT NULL,
    total_services_completed integer DEFAULT 0 NOT NULL,
    total_earnings numeric(12,2) DEFAULT 0.00 NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: service_providers_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.service_providers ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.service_providers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: service_provider_services; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.service_provider_services (
    id bigint NOT NULL,
    provider_id integer NOT NULL,
    service_category_id integer NOT NULL,
    is_primary boolean DEFAULT false NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: service_provider_services_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.service_provider_services ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.service_provider_services_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: service_request_declines; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.service_request_declines (
    id bigint NOT NULL,
    service_request_id integer NOT NULL,
    provider_id integer NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: service_request_declines_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.service_request_declines ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.service_request_declines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: service_requests; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.service_requests (
    id bigint NOT NULL,
    student_id integer NOT NULL,
    provider_id integer,
    category_id integer NOT NULL,
    property_id integer,
    title character varying(255) NOT NULL,
    description text,
    address text,
    latitude numeric(10,7),
    longitude numeric(10,7),
    scheduled_date date,
    scheduled_time time without time zone,
    service_amount numeric(10,2) DEFAULT 0.00 NOT NULL,
    platform_commission numeric(10,2) DEFAULT 0.00 NOT NULL,
    provider_payout numeric(10,2) DEFAULT 0.00 NOT NULL,
    status public.stayrent_enum_28 DEFAULT 'pending'::public.stayrent_enum_28,
    completion_notes text,
    cancellation_reason text,
    completed_at timestamp without time zone,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: service_requests_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.service_requests ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.service_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: service_reviews; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.service_reviews (
    id bigint NOT NULL,
    service_request_id integer NOT NULL,
    student_id integer NOT NULL,
    provider_id integer NOT NULL,
    rating smallint NOT NULL,
    comment text,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: service_reviews_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.service_reviews ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.service_reviews_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: subscription_plans; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.subscription_plans (
    id bigint NOT NULL,
    name character varying(100) NOT NULL,
    slug character varying(100) NOT NULL,
    description text,
    price numeric(10,2) DEFAULT 0.00 NOT NULL,
    duration_days integer DEFAULT 30 NOT NULL,
    max_properties integer DEFAULT 5 NOT NULL,
    features text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: subscription_plans_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.subscription_plans ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.subscription_plans_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: user_profiles; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.user_profiles (
    id bigint NOT NULL,
    user_id integer NOT NULL,
    date_of_birth date,
    gender public.stayrent_enum_30,
    bio text,
    occupation character varying(150),
    college_name character varying(255),
    college_place_id character varying(255),
    college_address character varying(255),
    college_latitude numeric(10,7),
    college_longitude numeric(10,7),
    college_city character varying(100),
    college_state character varying(100),
    college_country character varying(100),
    emergency_name character varying(150),
    emergency_phone character varying(20),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: user_profiles_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.user_profiles ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.user_profiles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: users; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.users (
    id bigint NOT NULL,
    uuid character(36) NOT NULL,
    full_name character varying(150) NOT NULL,
    email character varying(255) NOT NULL,
    phone character varying(20),
    password_hash character varying(255) NOT NULL,
    role public.stayrent_enum_29 DEFAULT 'student'::public.stayrent_enum_29,
    profile_photo character varying(500),
    location character varying(255),
    city character varying(100),
    area character varying(100),
    pincode character varying(20),
    state character varying(100),
    latitude numeric(10,7),
    longitude numeric(10,7),
    is_verified boolean DEFAULT false NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    is_demo boolean DEFAULT false NOT NULL,
    is_showcase boolean DEFAULT false NOT NULL,
    email_verified_at timestamp without time zone,
    phone_verified_at timestamp without time zone,
    last_login_at timestamp without time zone,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: users_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.users ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: verification_documents; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.verification_documents (
    id bigint NOT NULL,
    user_id integer NOT NULL,
    doc_type public.stayrent_enum_31 NOT NULL,
    doc_name character varying(150),
    file_path character varying(500) NOT NULL,
    status public.stayrent_enum_32 DEFAULT 'pending'::public.stayrent_enum_32,
    admin_remarks text,
    reviewed_by integer,
    reviewed_at timestamp without time zone,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: verification_documents_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.verification_documents ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.verification_documents_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: wallet_transactions; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.wallet_transactions (
    id bigint NOT NULL,
    provider_id integer NOT NULL,
    kind public.stayrent_enum_33 NOT NULL,
    amount numeric(10,2) NOT NULL,
    balance_after numeric(10,2) NOT NULL,
    source public.stayrent_enum_34 NOT NULL,
    source_id integer NOT NULL,
    payment_order_id integer,
    withdrawal_id integer,
    commission_id integer,
    gateway_payment_id character varying(64),
    gateway_refund_id character varying(64),
    description character varying(255),
    metadata text,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: wallet_transactions_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.wallet_transactions ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.wallet_transactions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: weekly_menu; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.weekly_menu (
    id bigint NOT NULL,
    provider_id integer NOT NULL,
    day public.stayrent_enum_35 NOT NULL,
    meal public.stayrent_enum_9 NOT NULL,
    item_name character varying(200) NOT NULL,
    description character varying(500),
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: weekly_menu_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.weekly_menu ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.weekly_menu_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: admin_logs admin_logs_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.admin_logs
    ADD CONSTRAINT admin_logs_pkey PRIMARY KEY (id);


--
-- Name: amenities amenities_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.amenities
    ADD CONSTRAINT amenities_pkey PRIMARY KEY (id);


--
-- Name: bookings bookings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bookings
    ADD CONSTRAINT bookings_pkey PRIMARY KEY (id);


--
-- Name: cities cities_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.cities
    ADD CONSTRAINT cities_pkey PRIMARY KEY (id);


--
-- Name: commissions commissions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.commissions
    ADD CONSTRAINT commissions_pkey PRIMARY KEY (id);


--
-- Name: complaints complaints_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.complaints
    ADD CONSTRAINT complaints_pkey PRIMARY KEY (id);


--
-- Name: contact_messages contact_messages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.contact_messages
    ADD CONSTRAINT contact_messages_pkey PRIMARY KEY (id);


--
-- Name: conversations conversations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.conversations
    ADD CONSTRAINT conversations_pkey PRIMARY KEY (id);


--
-- Name: email_verifications email_verifications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.email_verifications
    ADD CONSTRAINT email_verifications_pkey PRIMARY KEY (id);


--
-- Name: emergency_alerts emergency_alerts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.emergency_alerts
    ADD CONSTRAINT emergency_alerts_pkey PRIMARY KEY (id);


--
-- Name: emergency_contacts emergency_contacts_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.emergency_contacts
    ADD CONSTRAINT emergency_contacts_pkey PRIMARY KEY (id);


--
-- Name: favorites favorites_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.favorites
    ADD CONSTRAINT favorites_pkey PRIMARY KEY (id);


--
-- Name: food_media food_media_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.food_media
    ADD CONSTRAINT food_media_pkey PRIMARY KEY (id);


--
-- Name: food_orders food_orders_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.food_orders
    ADD CONSTRAINT food_orders_pkey PRIMARY KEY (id);


--
-- Name: food_subscriptions food_subscriptions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.food_subscriptions
    ADD CONSTRAINT food_subscriptions_pkey PRIMARY KEY (id);


--
-- Name: jwt_tokens jwt_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jwt_tokens
    ADD CONSTRAINT jwt_tokens_pkey PRIMARY KEY (id);


--
-- Name: meal_plans meal_plans_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meal_plans
    ADD CONSTRAINT meal_plans_pkey PRIMARY KEY (id);


--
-- Name: messages messages_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.messages
    ADD CONSTRAINT messages_pkey PRIMARY KEY (id);


--
-- Name: nearby_locations nearby_locations_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.nearby_locations
    ADD CONSTRAINT nearby_locations_pkey PRIMARY KEY (id);


--
-- Name: newsletter_subscribers newsletter_subscribers_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.newsletter_subscribers
    ADD CONSTRAINT newsletter_subscribers_pkey PRIMARY KEY (id);


--
-- Name: notifications notifications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notifications
    ADD CONSTRAINT notifications_pkey PRIMARY KEY (id);


--
-- Name: otp_sends otp_sends_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.otp_sends
    ADD CONSTRAINT otp_sends_pkey PRIMARY KEY (id);


--
-- Name: owner_subscriptions owner_subscriptions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.owner_subscriptions
    ADD CONSTRAINT owner_subscriptions_pkey PRIMARY KEY (id);


--
-- Name: owner_verifications owner_verifications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.owner_verifications
    ADD CONSTRAINT owner_verifications_pkey PRIMARY KEY (id);


--
-- Name: password_resets password_resets_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_resets
    ADD CONSTRAINT password_resets_pkey PRIMARY KEY (id);


--
-- Name: payment_orders payment_orders_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_orders
    ADD CONSTRAINT payment_orders_pkey PRIMARY KEY (id);


--
-- Name: payment_refunds payment_refunds_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_refunds
    ADD CONSTRAINT payment_refunds_pkey PRIMARY KEY (id);


--
-- Name: payments payments_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT payments_pkey PRIMARY KEY (id);


--
-- Name: phone_verifications phone_verifications_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.phone_verifications
    ADD CONSTRAINT phone_verifications_pkey PRIMARY KEY (id);


--
-- Name: platform_settings platform_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.platform_settings
    ADD CONSTRAINT platform_settings_pkey PRIMARY KEY (id);


--
-- Name: properties properties_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.properties
    ADD CONSTRAINT properties_pkey PRIMARY KEY (id);


--
-- Name: property_amenities property_amenities_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.property_amenities
    ADD CONSTRAINT property_amenities_pkey PRIMARY KEY (id);


--
-- Name: property_images property_images_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.property_images
    ADD CONSTRAINT property_images_pkey PRIMARY KEY (id);


--
-- Name: property_types property_types_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.property_types
    ADD CONSTRAINT property_types_pkey PRIMARY KEY (id);


--
-- Name: provider_food_settings provider_food_settings_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.provider_food_settings
    ADD CONSTRAINT provider_food_settings_pkey PRIMARY KEY (id);


--
-- Name: provider_wallets provider_wallets_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.provider_wallets
    ADD CONSTRAINT provider_wallets_pkey PRIMARY KEY (id);


--
-- Name: provider_withdrawals provider_withdrawals_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.provider_withdrawals
    ADD CONSTRAINT provider_withdrawals_pkey PRIMARY KEY (id);


--
-- Name: reviews reviews_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reviews
    ADD CONSTRAINT reviews_pkey PRIMARY KEY (id);


--
-- Name: room_types room_types_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.room_types
    ADD CONSTRAINT room_types_pkey PRIMARY KEY (id);


--
-- Name: service_categories service_categories_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_categories
    ADD CONSTRAINT service_categories_pkey PRIMARY KEY (id);


--
-- Name: service_providers service_providers_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_providers
    ADD CONSTRAINT service_providers_pkey PRIMARY KEY (id);


--
-- Name: service_request_declines service_request_declines_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_request_declines
    ADD CONSTRAINT service_request_declines_pkey PRIMARY KEY (id);


--
-- Name: service_requests service_requests_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_requests
    ADD CONSTRAINT service_requests_pkey PRIMARY KEY (id);


--
-- Name: service_reviews service_reviews_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_reviews
    ADD CONSTRAINT service_reviews_pkey PRIMARY KEY (id);


--
-- Name: subscription_plans subscription_plans_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.subscription_plans
    ADD CONSTRAINT subscription_plans_pkey PRIMARY KEY (id);


--
-- Name: user_profiles user_profiles_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_profiles
    ADD CONSTRAINT user_profiles_pkey PRIMARY KEY (id);


--
-- Name: users users_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);


--
-- Name: verification_documents verification_documents_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.verification_documents
    ADD CONSTRAINT verification_documents_pkey PRIMARY KEY (id);


--
-- Name: wallet_transactions wallet_transactions_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.wallet_transactions
    ADD CONSTRAINT wallet_transactions_pkey PRIMARY KEY (id);


--
-- Name: weekly_menu weekly_menu_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.weekly_menu
    ADD CONSTRAINT weekly_menu_pkey PRIMARY KEY (id);


--
-- Name: fk_cplt_resolver; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_cplt_resolver ON public.complaints USING btree (resolved_by);


--
-- Name: fk_fav; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX fk_fav ON public.favorites USING btree (user_id, property_id);


--
-- Name: fk_fav_property; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_fav_property ON public.favorites USING btree (property_id);


--
-- Name: fk_ford_plan; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_ford_plan ON public.food_orders USING btree (plan_id);


--
-- Name: fk_fsub_plan; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_fsub_plan ON public.food_subscriptions USING btree (plan_id);


--
-- Name: fk_msg_sender; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_msg_sender ON public.messages USING btree (sender_id);


--
-- Name: fk_os_plan; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_os_plan ON public.owner_subscriptions USING btree (plan_id);


--
-- Name: fk_ov_reviewer; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_ov_reviewer ON public.owner_verifications USING btree (reviewed_by);


--
-- Name: fk_pa_amenity; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_pa_amenity ON public.property_amenities USING btree (amenity_id);


--
-- Name: fk_pay_subscription; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_pay_subscription ON public.payments USING btree (subscription_id);


--
-- Name: fk_ps_admin; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_ps_admin ON public.platform_settings USING btree (updated_by);


--
-- Name: fk_rev_booking; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_rev_booking ON public.reviews USING btree (booking_id);


--
-- Name: fk_sr_property; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_sr_property ON public.service_requests USING btree (property_id);


--
-- Name: fk_srd_provider; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_srd_provider ON public.service_request_declines USING btree (provider_id);


--
-- Name: fk_srev_provider; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_srev_provider ON public.service_reviews USING btree (provider_id);


--
-- Name: fk_srev_student; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_srev_student ON public.service_reviews USING btree (student_id);


--
-- Name: fk_vd_reviewer; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX fk_vd_reviewer ON public.verification_documents USING btree (reviewed_by);


--
-- Name: ft_prop_search; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX ft_prop_search ON public.properties USING btree (title, address, city);


--
-- Name: idx_al_action; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_al_action ON public.admin_logs USING btree (action);


--
-- Name: idx_al_admin; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_al_admin ON public.admin_logs USING btree (admin_id);


--
-- Name: idx_bk_owner; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_bk_owner ON public.bookings USING btree (owner_id);


--
-- Name: idx_bk_prop_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_bk_prop_status ON public.bookings USING btree (property_id, status);


--
-- Name: idx_bk_property; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_bk_property ON public.bookings USING btree (property_id);


--
-- Name: idx_bk_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_bk_status ON public.bookings USING btree (status);


--
-- Name: idx_bk_student; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_bk_student ON public.bookings USING btree (student_id);


--
-- Name: idx_cm_created; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_cm_created ON public.contact_messages USING btree (created_at);


--
-- Name: idx_cm_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_cm_status ON public.contact_messages USING btree (status);


--
-- Name: idx_comm_provider; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_comm_provider ON public.commissions USING btree (provider_id);


--
-- Name: idx_comm_request; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_comm_request ON public.commissions USING btree (service_request_id);


--
-- Name: idx_comm_source; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_comm_source ON public.commissions USING btree (source);


--
-- Name: idx_comm_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_comm_status ON public.commissions USING btree (status);


--
-- Name: idx_conv_receiver; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_conv_receiver ON public.conversations USING btree (receiver_id);


--
-- Name: idx_conv_sender; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_conv_sender ON public.conversations USING btree (sender_id);


--
-- Name: idx_conv_users; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_conv_users ON public.conversations USING btree (sender_id, receiver_id);


--
-- Name: idx_cplt_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_cplt_status ON public.complaints USING btree (status);


--
-- Name: idx_cplt_user; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_cplt_user ON public.complaints USING btree (user_id);


--
-- Name: idx_ea_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_ea_status ON public.emergency_alerts USING btree (status);


--
-- Name: idx_ea_user; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_ea_user ON public.emergency_alerts USING btree (user_id);


--
-- Name: idx_ec_user; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_ec_user ON public.emergency_contacts USING btree (user_id);


--
-- Name: idx_ev_token; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_ev_token ON public.email_verifications USING btree (token);


--
-- Name: idx_ev_user; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_ev_user ON public.email_verifications USING btree (user_id);


--
-- Name: idx_fm_provider; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_fm_provider ON public.food_media USING btree (provider_id);


--
-- Name: idx_fm_type; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_fm_type ON public.food_media USING btree (media_type);


--
-- Name: idx_ford_provider; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_ford_provider ON public.food_orders USING btree (provider_id);


--
-- Name: idx_ford_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_ford_status ON public.food_orders USING btree (status);


--
-- Name: idx_ford_student; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_ford_student ON public.food_orders USING btree (student_id);


--
-- Name: idx_fsub_provider; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_fsub_provider ON public.food_subscriptions USING btree (provider_id);


--
-- Name: idx_fsub_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_fsub_status ON public.food_subscriptions USING btree (status);


--
-- Name: idx_fsub_student; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_fsub_student ON public.food_subscriptions USING btree (student_id);


--
-- Name: idx_jwt_expires; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_jwt_expires ON public.jwt_tokens USING btree (expires_at);


--
-- Name: idx_jwt_user; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_jwt_user ON public.jwt_tokens USING btree (user_id);


--
-- Name: idx_mp_duration; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_mp_duration ON public.meal_plans USING btree (duration);


--
-- Name: idx_mp_provider; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_mp_provider ON public.meal_plans USING btree (provider_id);


--
-- Name: idx_msg_conv_read; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_msg_conv_read ON public.messages USING btree (conversation_id, is_read);


--
-- Name: idx_msg_conversation; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_msg_conversation ON public.messages USING btree (conversation_id);


--
-- Name: idx_nl_property; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_nl_property ON public.nearby_locations USING btree (property_id);


--
-- Name: idx_nl_type; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_nl_type ON public.nearby_locations USING btree (location_type);


--
-- Name: idx_notif_read; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_notif_read ON public.notifications USING btree (is_read);


--
-- Name: idx_notif_user; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_notif_user ON public.notifications USING btree (user_id);


--
-- Name: idx_notif_user_read; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_notif_user_read ON public.notifications USING btree (user_id, is_read);


--
-- Name: idx_os_ip_sent; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_os_ip_sent ON public.otp_sends USING btree (ip_address, sent_at);


--
-- Name: idx_os_owner; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_os_owner ON public.owner_subscriptions USING btree (owner_id);


--
-- Name: idx_os_phone_sent; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_os_phone_sent ON public.otp_sends USING btree (phone, sent_at);


--
-- Name: idx_os_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_os_status ON public.owner_subscriptions USING btree (status);


--
-- Name: idx_pay_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pay_status ON public.payments USING btree (status);


--
-- Name: idx_pay_user; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pay_user ON public.payments USING btree (user_id);


--
-- Name: idx_pfs_pref; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pfs_pref ON public.provider_food_settings USING btree (meal_preference);


--
-- Name: idx_pfs_type; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pfs_type ON public.provider_food_settings USING btree (food_type);


--
-- Name: idx_pi_property; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pi_property ON public.property_images USING btree (property_id);


--
-- Name: idx_po_ref; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_po_ref ON public.payment_orders USING btree (kind, ref_id, status);


--
-- Name: idx_po_user; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_po_user ON public.payment_orders USING btree (user_id);


--
-- Name: idx_pr_expires; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pr_expires ON public.password_resets USING btree (expires_at);


--
-- Name: idx_pr_payment; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pr_payment ON public.payment_refunds USING btree (payment_id);


--
-- Name: idx_pr_po; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pr_po ON public.payment_refunds USING btree (payment_order_id);


--
-- Name: idx_pr_token; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pr_token ON public.password_resets USING btree (token);


--
-- Name: idx_pr_user; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pr_user ON public.password_resets USING btree (user_id);


--
-- Name: idx_prop_available; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_prop_available ON public.properties USING btree (is_available);


--
-- Name: idx_prop_city; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_prop_city ON public.properties USING btree (city);


--
-- Name: idx_prop_location; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_prop_location ON public.properties USING btree (latitude, longitude);


--
-- Name: idx_prop_owner; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_prop_owner ON public.properties USING btree (owner_id);


--
-- Name: idx_prop_rent; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_prop_rent ON public.properties USING btree (rent_amount);


--
-- Name: idx_prop_room; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_prop_room ON public.properties USING btree (room_type_id);


--
-- Name: idx_prop_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_prop_status ON public.properties USING btree (status);


--
-- Name: idx_prop_type; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_prop_type ON public.properties USING btree (property_type_id);


--
-- Name: idx_pv_expires; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pv_expires ON public.phone_verifications USING btree (expires_at);


--
-- Name: idx_pv_phone; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pv_phone ON public.phone_verifications USING btree (phone);


--
-- Name: idx_pwd_provider; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pwd_provider ON public.provider_withdrawals USING btree (provider_id);


--
-- Name: idx_pwd_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pwd_status ON public.provider_withdrawals USING btree (status);


--
-- Name: idx_rev_property; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_rev_property ON public.reviews USING btree (property_id);


--
-- Name: idx_rev_property_rating; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_rev_property_rating ON public.reviews USING btree (property_id, rating);


--
-- Name: idx_rev_student; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_rev_student ON public.reviews USING btree (student_id);


--
-- Name: idx_sp_available; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_sp_available ON public.service_providers USING btree (is_available);


--
-- Name: idx_sp_category; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_sp_category ON public.service_providers USING btree (category_id);


--
-- Name: idx_sp_location; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_sp_location ON public.service_providers USING btree (latitude, longitude);


--
-- Name: idx_sps_category; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_sps_category ON public.service_provider_services USING btree (service_category_id);


--
-- Name: idx_sps_primary; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_sps_primary ON public.service_provider_services USING btree (provider_id) WHERE (is_primary = true);


--
-- Name: idx_sps_provider; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_sps_provider ON public.service_provider_services USING btree (provider_id);


--
-- Name: idx_sr_category; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_sr_category ON public.service_requests USING btree (category_id);


--
-- Name: idx_sr_provider; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_sr_provider ON public.service_requests USING btree (provider_id);


--
-- Name: idx_sr_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_sr_status ON public.service_requests USING btree (status);


--
-- Name: idx_sr_student; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_sr_student ON public.service_requests USING btree (student_id);


--
-- Name: idx_srev_request; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_srev_request ON public.service_reviews USING btree (service_request_id);


--
-- Name: idx_users_active; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_users_active ON public.users USING btree (is_active);


--
-- Name: idx_users_city; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_users_city ON public.users USING btree (city);


--
-- Name: idx_users_role; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_users_role ON public.users USING btree (role);


--
-- Name: idx_vd_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_vd_status ON public.verification_documents USING btree (status);


--
-- Name: idx_vd_user; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_vd_user ON public.verification_documents USING btree (user_id);


--
-- Name: idx_wm_provider; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_wm_provider ON public.weekly_menu USING btree (provider_id);


--
-- Name: idx_wt_provider; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_wt_provider ON public.wallet_transactions USING btree (provider_id, created_at);


--
-- Name: uk_amenities_name; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_amenities_name ON public.amenities USING btree (name);


--
-- Name: uk_city_state; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_city_state ON public.cities USING btree (name, state);


--
-- Name: uk_comm_food_order; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_comm_food_order ON public.commissions USING btree (food_order_id);


--
-- Name: uk_comm_food_subscription; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_comm_food_subscription ON public.commissions USING btree (food_subscription_id);


--
-- Name: uk_comm_request; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_comm_request ON public.commissions USING btree (service_request_id);


--
-- Name: uk_ov_user; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_ov_user ON public.owner_verifications USING btree (user_id);


--
-- Name: uk_pa; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_pa ON public.property_amenities USING btree (property_id, amenity_id);


--
-- Name: uk_pfs_provider; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_pfs_provider ON public.provider_food_settings USING btree (provider_id);


--
-- Name: uk_po_gateway_order; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_po_gateway_order ON public.payment_orders USING btree (gateway_order_id);


--
-- Name: uk_po_gateway_payment; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_po_gateway_payment ON public.payment_orders USING btree (gateway_payment_id);


--
-- Name: uk_po_receipt; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_po_receipt ON public.payment_orders USING btree (receipt);


--
-- Name: uk_pr_gateway_refund; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_pr_gateway_refund ON public.payment_refunds USING btree (gateway_refund_id);


--
-- Name: uk_profile_user; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_profile_user ON public.user_profiles USING btree (user_id);


--
-- Name: uk_ps_key; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_ps_key ON public.platform_settings USING btree (setting_key);


--
-- Name: uk_pt_slug; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_pt_slug ON public.property_types USING btree (slug);


--
-- Name: uk_pw_provider; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_pw_provider ON public.provider_wallets USING btree (provider_id);


--
-- Name: uk_rt_slug; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_rt_slug ON public.room_types USING btree (slug);


--
-- Name: uk_sc_slug; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_sc_slug ON public.service_categories USING btree (slug);


--
-- Name: uk_sp_slug; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_sp_slug ON public.subscription_plans USING btree (slug);


--
-- Name: uk_sp_user; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_sp_user ON public.service_providers USING btree (user_id);


--
-- Name: uk_srd_pair; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_srd_pair ON public.service_request_declines USING btree (service_request_id, provider_id);


--
-- Name: uk_users_email; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_users_email ON public.users USING btree (email);


--
-- Name: uk_users_phone; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_users_phone ON public.users USING btree (phone);


--
-- Name: uk_users_uuid; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_users_uuid ON public.users USING btree (uuid);


--
-- Name: uk_wm_cell; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_wm_cell ON public.weekly_menu USING btree (provider_id, day, meal);


--
-- Name: uk_wt_credit; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_wt_credit ON public.wallet_transactions USING btree (source, source_id, kind);


--
-- Name: uk_wt_gateway_refund; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uk_wt_gateway_refund ON public.wallet_transactions USING btree (gateway_refund_id);


--
-- Name: uq_nl_email; Type: INDEX; Schema: public; Owner: -
--

CREATE UNIQUE INDEX uq_nl_email ON public.newsletter_subscribers USING btree (email);


--
-- Name: bookings trg_bookings_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_bookings_upd BEFORE UPDATE ON public.bookings FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: commissions trg_commissions_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_commissions_upd BEFORE UPDATE ON public.commissions FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: complaints trg_complaints_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_complaints_upd BEFORE UPDATE ON public.complaints FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: food_orders trg_food_orders_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_food_orders_upd BEFORE UPDATE ON public.food_orders FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: food_subscriptions trg_food_subscriptions_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_food_subscriptions_upd BEFORE UPDATE ON public.food_subscriptions FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: meal_plans trg_meal_plans_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_meal_plans_upd BEFORE UPDATE ON public.meal_plans FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: owner_subscriptions trg_owner_subscriptions_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_owner_subscriptions_upd BEFORE UPDATE ON public.owner_subscriptions FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: owner_verifications trg_owner_verifications_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_owner_verifications_upd BEFORE UPDATE ON public.owner_verifications FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: payment_orders trg_payment_orders_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_payment_orders_upd BEFORE UPDATE ON public.payment_orders FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: payments trg_payments_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_payments_upd BEFORE UPDATE ON public.payments FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: platform_settings trg_platform_settings_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_platform_settings_upd BEFORE UPDATE ON public.platform_settings FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: properties trg_properties_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_properties_upd BEFORE UPDATE ON public.properties FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: provider_food_settings trg_provider_food_settings_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_provider_food_settings_upd BEFORE UPDATE ON public.provider_food_settings FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: provider_wallets trg_provider_wallets_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_provider_wallets_upd BEFORE UPDATE ON public.provider_wallets FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: reviews trg_reviews_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_reviews_upd BEFORE UPDATE ON public.reviews FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: service_providers trg_service_providers_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_service_providers_upd BEFORE UPDATE ON public.service_providers FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: service_requests trg_service_requests_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_service_requests_upd BEFORE UPDATE ON public.service_requests FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: user_profiles trg_user_profiles_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_user_profiles_upd BEFORE UPDATE ON public.user_profiles FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: users trg_users_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_users_upd BEFORE UPDATE ON public.users FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: weekly_menu trg_weekly_menu_upd; Type: TRIGGER; Schema: public; Owner: -
--

CREATE TRIGGER trg_weekly_menu_upd BEFORE UPDATE ON public.weekly_menu FOR EACH ROW EXECUTE FUNCTION public.set_updated_at();


--
-- Name: admin_logs fk_al_admin; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.admin_logs
    ADD CONSTRAINT fk_al_admin FOREIGN KEY (admin_id) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: bookings fk_bk_owner; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bookings
    ADD CONSTRAINT fk_bk_owner FOREIGN KEY (owner_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: bookings fk_bk_property; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bookings
    ADD CONSTRAINT fk_bk_property FOREIGN KEY (property_id) REFERENCES public.properties(id) ON DELETE CASCADE;


--
-- Name: bookings fk_bk_student; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.bookings
    ADD CONSTRAINT fk_bk_student FOREIGN KEY (student_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: commissions fk_comm_provider; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.commissions
    ADD CONSTRAINT fk_comm_provider FOREIGN KEY (provider_id) REFERENCES public.service_providers(id) ON DELETE CASCADE;


--
-- Name: commissions fk_comm_request; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.commissions
    ADD CONSTRAINT fk_comm_request FOREIGN KEY (service_request_id) REFERENCES public.service_requests(id) ON DELETE CASCADE;


--
-- Name: conversations fk_conv_receiver; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.conversations
    ADD CONSTRAINT fk_conv_receiver FOREIGN KEY (receiver_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: conversations fk_conv_sender; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.conversations
    ADD CONSTRAINT fk_conv_sender FOREIGN KEY (sender_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: complaints fk_cplt_resolver; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.complaints
    ADD CONSTRAINT fk_cplt_resolver FOREIGN KEY (resolved_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: complaints fk_cplt_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.complaints
    ADD CONSTRAINT fk_cplt_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: emergency_alerts fk_ea_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.emergency_alerts
    ADD CONSTRAINT fk_ea_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: emergency_contacts fk_ec_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.emergency_contacts
    ADD CONSTRAINT fk_ec_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: email_verifications fk_ev_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.email_verifications
    ADD CONSTRAINT fk_ev_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: favorites fk_fav_property; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.favorites
    ADD CONSTRAINT fk_fav_property FOREIGN KEY (property_id) REFERENCES public.properties(id) ON DELETE CASCADE;


--
-- Name: favorites fk_fav_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.favorites
    ADD CONSTRAINT fk_fav_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: food_media fk_fm_provider; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.food_media
    ADD CONSTRAINT fk_fm_provider FOREIGN KEY (provider_id) REFERENCES public.service_providers(id) ON DELETE CASCADE;


--
-- Name: food_orders fk_ford_plan; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.food_orders
    ADD CONSTRAINT fk_ford_plan FOREIGN KEY (plan_id) REFERENCES public.meal_plans(id) ON DELETE SET NULL;


--
-- Name: food_orders fk_ford_provider; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.food_orders
    ADD CONSTRAINT fk_ford_provider FOREIGN KEY (provider_id) REFERENCES public.service_providers(id) ON DELETE CASCADE;


--
-- Name: food_orders fk_ford_student; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.food_orders
    ADD CONSTRAINT fk_ford_student FOREIGN KEY (student_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: food_subscriptions fk_fsub_plan; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.food_subscriptions
    ADD CONSTRAINT fk_fsub_plan FOREIGN KEY (plan_id) REFERENCES public.meal_plans(id) ON DELETE RESTRICT;


--
-- Name: food_subscriptions fk_fsub_provider; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.food_subscriptions
    ADD CONSTRAINT fk_fsub_provider FOREIGN KEY (provider_id) REFERENCES public.service_providers(id) ON DELETE CASCADE;


--
-- Name: food_subscriptions fk_fsub_student; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.food_subscriptions
    ADD CONSTRAINT fk_fsub_student FOREIGN KEY (student_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: jwt_tokens fk_jwt_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jwt_tokens
    ADD CONSTRAINT fk_jwt_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: meal_plans fk_mp_provider; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.meal_plans
    ADD CONSTRAINT fk_mp_provider FOREIGN KEY (provider_id) REFERENCES public.service_providers(id) ON DELETE CASCADE;


--
-- Name: messages fk_msg_conversation; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.messages
    ADD CONSTRAINT fk_msg_conversation FOREIGN KEY (conversation_id) REFERENCES public.conversations(id) ON DELETE CASCADE;


--
-- Name: messages fk_msg_sender; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.messages
    ADD CONSTRAINT fk_msg_sender FOREIGN KEY (sender_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: nearby_locations fk_nl_property; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.nearby_locations
    ADD CONSTRAINT fk_nl_property FOREIGN KEY (property_id) REFERENCES public.properties(id) ON DELETE CASCADE;


--
-- Name: notifications fk_notif_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.notifications
    ADD CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: owner_subscriptions fk_os_owner; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.owner_subscriptions
    ADD CONSTRAINT fk_os_owner FOREIGN KEY (owner_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: owner_subscriptions fk_os_plan; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.owner_subscriptions
    ADD CONSTRAINT fk_os_plan FOREIGN KEY (plan_id) REFERENCES public.subscription_plans(id) ON DELETE RESTRICT;


--
-- Name: owner_verifications fk_ov_reviewer; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.owner_verifications
    ADD CONSTRAINT fk_ov_reviewer FOREIGN KEY (reviewed_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: owner_verifications fk_ov_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.owner_verifications
    ADD CONSTRAINT fk_ov_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: property_amenities fk_pa_amenity; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.property_amenities
    ADD CONSTRAINT fk_pa_amenity FOREIGN KEY (amenity_id) REFERENCES public.amenities(id) ON DELETE CASCADE;


--
-- Name: property_amenities fk_pa_property; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.property_amenities
    ADD CONSTRAINT fk_pa_property FOREIGN KEY (property_id) REFERENCES public.properties(id) ON DELETE CASCADE;


--
-- Name: payments fk_pay_subscription; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT fk_pay_subscription FOREIGN KEY (subscription_id) REFERENCES public.owner_subscriptions(id) ON DELETE SET NULL;


--
-- Name: payments fk_pay_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payments
    ADD CONSTRAINT fk_pay_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: provider_food_settings fk_pfs_provider; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.provider_food_settings
    ADD CONSTRAINT fk_pfs_provider FOREIGN KEY (provider_id) REFERENCES public.service_providers(id) ON DELETE CASCADE;


--
-- Name: property_images fk_pi_property; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.property_images
    ADD CONSTRAINT fk_pi_property FOREIGN KEY (property_id) REFERENCES public.properties(id) ON DELETE CASCADE;


--
-- Name: payment_orders fk_po_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_orders
    ADD CONSTRAINT fk_po_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: payment_refunds fk_pr_pay; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_refunds
    ADD CONSTRAINT fk_pr_pay FOREIGN KEY (payment_id) REFERENCES public.payments(id) ON DELETE SET NULL;


--
-- Name: payment_refunds fk_pr_po; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.payment_refunds
    ADD CONSTRAINT fk_pr_po FOREIGN KEY (payment_order_id) REFERENCES public.payment_orders(id) ON DELETE SET NULL;


--
-- Name: password_resets fk_pr_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.password_resets
    ADD CONSTRAINT fk_pr_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: user_profiles fk_profile_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.user_profiles
    ADD CONSTRAINT fk_profile_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: properties fk_prop_owner; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.properties
    ADD CONSTRAINT fk_prop_owner FOREIGN KEY (owner_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: properties fk_prop_room; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.properties
    ADD CONSTRAINT fk_prop_room FOREIGN KEY (room_type_id) REFERENCES public.room_types(id) ON DELETE SET NULL;


--
-- Name: properties fk_prop_type; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.properties
    ADD CONSTRAINT fk_prop_type FOREIGN KEY (property_type_id) REFERENCES public.property_types(id) ON DELETE SET NULL;


--
-- Name: platform_settings fk_ps_admin; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.platform_settings
    ADD CONSTRAINT fk_ps_admin FOREIGN KEY (updated_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: provider_wallets fk_pw_provider; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.provider_wallets
    ADD CONSTRAINT fk_pw_provider FOREIGN KEY (provider_id) REFERENCES public.service_providers(id) ON DELETE CASCADE;


--
-- Name: provider_withdrawals fk_pwd_provider; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.provider_withdrawals
    ADD CONSTRAINT fk_pwd_provider FOREIGN KEY (provider_id) REFERENCES public.service_providers(id) ON DELETE CASCADE;


--
-- Name: reviews fk_rev_booking; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reviews
    ADD CONSTRAINT fk_rev_booking FOREIGN KEY (booking_id) REFERENCES public.bookings(id) ON DELETE SET NULL;


--
-- Name: reviews fk_rev_property; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reviews
    ADD CONSTRAINT fk_rev_property FOREIGN KEY (property_id) REFERENCES public.properties(id) ON DELETE CASCADE;


--
-- Name: reviews fk_rev_student; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.reviews
    ADD CONSTRAINT fk_rev_student FOREIGN KEY (student_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: service_providers fk_sp_category; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_providers
    ADD CONSTRAINT fk_sp_category FOREIGN KEY (category_id) REFERENCES public.service_categories(id) ON DELETE RESTRICT;


--
-- Name: service_providers fk_sp_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_providers
    ADD CONSTRAINT fk_sp_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: service_provider_services fk_sps_category; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_provider_services
    ADD CONSTRAINT fk_sps_category FOREIGN KEY (service_category_id) REFERENCES public.service_categories(id) ON DELETE CASCADE;


--
-- Name: service_provider_services fk_sps_provider; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_provider_services
    ADD CONSTRAINT fk_sps_provider FOREIGN KEY (provider_id) REFERENCES public.service_providers(id) ON DELETE CASCADE;


--
-- Name: service_provider_services uk_sps_provider_category; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_provider_services
    ADD CONSTRAINT uk_sps_provider_category UNIQUE (provider_id, service_category_id);


--
-- Name: service_requests fk_sr_category; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_requests
    ADD CONSTRAINT fk_sr_category FOREIGN KEY (category_id) REFERENCES public.service_categories(id) ON DELETE RESTRICT;


--
-- Name: service_requests fk_sr_property; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_requests
    ADD CONSTRAINT fk_sr_property FOREIGN KEY (property_id) REFERENCES public.properties(id) ON DELETE SET NULL;


--
-- Name: service_requests fk_sr_provider; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_requests
    ADD CONSTRAINT fk_sr_provider FOREIGN KEY (provider_id) REFERENCES public.service_providers(id) ON DELETE SET NULL;


--
-- Name: service_requests fk_sr_student; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_requests
    ADD CONSTRAINT fk_sr_student FOREIGN KEY (student_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: service_request_declines fk_srd_provider; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_request_declines
    ADD CONSTRAINT fk_srd_provider FOREIGN KEY (provider_id) REFERENCES public.service_providers(id) ON DELETE CASCADE;


--
-- Name: service_request_declines fk_srd_request; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_request_declines
    ADD CONSTRAINT fk_srd_request FOREIGN KEY (service_request_id) REFERENCES public.service_requests(id) ON DELETE CASCADE;


--
-- Name: service_reviews fk_srev_provider; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_reviews
    ADD CONSTRAINT fk_srev_provider FOREIGN KEY (provider_id) REFERENCES public.service_providers(id) ON DELETE CASCADE;


--
-- Name: service_reviews fk_srev_request; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_reviews
    ADD CONSTRAINT fk_srev_request FOREIGN KEY (service_request_id) REFERENCES public.service_requests(id) ON DELETE CASCADE;


--
-- Name: service_reviews fk_srev_student; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.service_reviews
    ADD CONSTRAINT fk_srev_student FOREIGN KEY (student_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: verification_documents fk_vd_reviewer; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.verification_documents
    ADD CONSTRAINT fk_vd_reviewer FOREIGN KEY (reviewed_by) REFERENCES public.users(id) ON DELETE SET NULL;


--
-- Name: verification_documents fk_vd_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.verification_documents
    ADD CONSTRAINT fk_vd_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- Name: weekly_menu fk_wm_provider; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.weekly_menu
    ADD CONSTRAINT fk_wm_provider FOREIGN KEY (provider_id) REFERENCES public.service_providers(id) ON DELETE CASCADE;


--
-- Name: wallet_transactions fk_wt_provider; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.wallet_transactions
    ADD CONSTRAINT fk_wt_provider FOREIGN KEY (provider_id) REFERENCES public.service_providers(id) ON DELETE CASCADE;


--
-- Name: device_tokens; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.device_tokens (
    id integer NOT NULL,
    user_id integer NOT NULL,
    token text NOT NULL,
    platform character varying(16) NOT NULL,
    app character varying(32) NOT NULL,
    created_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp without time zone DEFAULT CURRENT_TIMESTAMP
);


--
-- Name: device_tokens_id_seq; Type: SEQUENCE; Schema: public; Owner: -
--

ALTER TABLE public.device_tokens ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME public.device_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);


--
-- Name: device_tokens device_tokens_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.device_tokens
    ADD CONSTRAINT device_tokens_pkey PRIMARY KEY (id);


--
-- Name: device_tokens uk_device_token; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.device_tokens
    ADD CONSTRAINT uk_device_token UNIQUE (token);


--
-- Name: idx_dt_user; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_dt_user ON public.device_tokens USING btree (user_id);


--
-- Name: idx_dt_platform; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_dt_platform ON public.device_tokens USING btree (platform);


--
-- Name: device_tokens fk_dt_user; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.device_tokens
    ADD CONSTRAINT fk_dt_user FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE;


--
-- PostgreSQL database dump complete
--

\unrestrict CmstYbLhZ9ubHrBvBBMV9xvbz7c1qyGrwizG99Xv6GvvZd8FrApKl075Tt8CHnV

