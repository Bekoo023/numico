import { Navigate, useLocation } from "react-router-dom";
import { useAuth } from "../context/AuthContext";
import React from "react";

const ProtectedRoute: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const { user, token } = useAuth();
  const location = useLocation();

  if (!user || !token) {
    const emailVerified = location.pathname === "/dashboard"
      && new URLSearchParams(location.search).get("verificatie") === "gelukt";
    return <Navigate to={emailVerified ? "/login?verificatie=gelukt" : "/login"} state={{ from: location }} replace />;
  }

  return <>{children}</>;
};

export default ProtectedRoute;
